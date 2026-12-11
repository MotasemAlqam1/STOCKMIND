<?php

namespace App\Services\AI;

use App\Enums\{AiChatStatus, AiIntent, UserRole};
use App\Models\{AiChat, User};
use App\Services\Company\OperationalWrite;
use App\Services\Company\Intelligence\AnalyticsSnapshot;
use App\Services\AccountAccess;
use App\Support\Platform\Conflict;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\{Builder, ModelNotFoundException};
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Crypt};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AiConversationService
{
    private const ROLES = [UserRole::CompanyAdmin, UserRole::WarehouseManager, UserRole::WarehouseEmployee, UserRole::PurchasingOfficer];
    private const SCAN_LIMIT = 60;
    private const GENERATION_TTL = 60;

    public function __construct(
        private readonly OperationalWrite $writes,
        private readonly AiFacts $facts,
        private readonly AiChatService $chat,
        private readonly AnalyticsSnapshot $snapshot,
        private readonly AccountAccess $accounts,
    ) {}

    public function send(Request $request, array $input): array
    {
        $actor = $request->user();
        $intent = AiIntent::from($input['intent']);
        $selector = ['warehouse_id' => $input['args']['warehouse_id'], $intent->subject() => $input['args'][$intent->subject()]];
        $key = $input['conversation_key'] ?? (string) Str::uuid();
        $locale = $input['locale'];
        $question = $input['question'];

        $userLock = Cache::lock('ai-generation:user:'.$actor->id, self::GENERATION_TTL);
        if (!$userLock->get()) {
            $this->busy();
        }
        $tenantLock = null;
        try {
            foreach (range(1, 2) as $slot) {
                $lock = Cache::lock("ai-generation:company:{$actor->company_id}:{$slot}", self::GENERATION_TTL);
                if ($lock->get()) {
                    $tenantLock = $lock;
                    break;
                }
            }
            if ($tenantLock === null) {
                $this->busy();
            }

            $turn = $this->writes->runForOperations($request, self::ROLES, 'company.ai.use',
                function ($company, User $current) use ($intent, $selector, $key, $locale, $question, $input): AiChat {
                    if (isset($input['conversation_key'])) {
                        $previous = $this->recent($current)->where('conversation_key', $key)->latest('id')->firstOrFail();
                        $metadata = $this->visible($current, $previous);
                        abort_unless($metadata, 404);
                        if ($metadata['intent'] !== $intent->value || $metadata['selector'] !== $selector) {
                            throw new Conflict('ai_conversation_scope_conflict', 'Start a new conversation for a different topic or resource.');
                        }
                    }
                    $this->facts->authorize($current, $intent, $selector);
                    $turn = new AiChat;
                    $turn->forceFill([
                        'company_id' => $company->id, 'user_id' => $current->id, 'conversation_key' => $key,
                        'warehouse_id' => $selector['warehouse_id'], 'question' => $question,
                        'model' => config('ai.ollama.model'), 'status' => AiChatStatus::Pending,
                        'access_scope' => $this->seal($company->id, $current->id, $key, $question, $intent, $selector, $locale),
                    ])->save();

                    return $turn;
                });

            try {
                // All data is picked by Laravel. The provider receives a bounded projection outside database locks.
                $data = $this->snapshot->run(function () use ($actor, $intent, $selector, $input): array {
                    $current = $this->accounts->current($actor);
                    abort_unless($current && $current->company_id === $actor->company_id, 403);
                    $this->facts->authorize($current, $intent, $selector);

                    return $this->facts->read($current, $intent, $input['args']);
                });
                $this->writes->runForOperations($request, self::ROLES, 'company.ai.use',
                    function ($company, User $current) use ($intent, $selector, $data): void {
                        $this->facts->authorize($current, $intent, $selector);
                        abort_unless($this->visibleSuppliers($intent, $selector, $data), 404);
                    });
                $ranking = $this->facts->available($intent, $data)
                    ? $this->chat->grounded($question, $locale, $data, $intent->value) : null;
                $outcome = match (true) {
                    !$this->facts->available($intent, $data) => 'insufficient_data',
                    $ranking === null => 'facts_only',
                    default => 'answered',
                };
                $data = array_replace(array_intersect_key($data, array_flip($ranking ?? [])), $data);

                return $this->writes->runForOperations($request, self::ROLES, 'company.ai.use',
                    function ($company, User $current) use ($turn, $intent, $selector, $locale, $question, $key, $outcome, $data): array {
                        $this->facts->authorize($current, $intent, $selector);
                        abort_unless($this->visibleSuppliers($intent, $selector, $data), 404);
                        $answer = AiAnswer::render($intent, $locale, $data, $outcome);
                        $turn->forceFill([
                            'answer' => $answer, 'status' => AiChatStatus::Completed,
                            'access_scope' => $this->seal($company->id, $current->id, $key, $question, $intent, $selector, $locale, $outcome, $data),
                        ])->save();

                        return $this->present($turn, $this->open($turn));
                    });
            } catch (Throwable $error) {
                $turn->forceFill(['status' => AiChatStatus::Failed])->save();
                throw $error;
            }
        } finally {
            $tenantLock?->release();
            $userLock->release();
        }
    }

    public function list(User $actor, ?string $cursor, int $limit): array
    {
        $before = $this->cursor($actor, 'list', $cursor);
        // Group by the complete retained history before applying the keyset bound.
        $latest = $this->recent($actor)->selectRaw('MAX(id) AS id')->groupBy('conversation_key')
            ->when($before, fn (Builder $rows) => $rows->havingRaw('MAX(id) < ?', [$before]))
            ->orderByDesc('id')->limit(self::SCAN_LIMIT + 1);
        $rows = $this->recent($actor)->joinSub($latest->toBase(), 'recent_conversations', 'recent_conversations.id', '=', 'ai_chats.id')
            ->orderByDesc('ai_chats.id')->get(['ai_chats.*']);

        return $this->page($actor, 'list', $rows, $limit, fn (AiChat $row, array $metadata) => [
            'conversation_key' => $row->conversation_key, 'intent' => $metadata['intent'], 'updated_at' => $row->updated_at->toISOString(),
        ]);
    }

    public function show(User $actor, string $key, ?string $cursor, int $limit): array
    {
        $base = $this->recent($actor)->where('conversation_key', $key);
        $latest = (clone $base)->latest('id')->firstOrFail();
        $metadata = $this->visible($actor, $latest);
        abort_unless($metadata, 404);
        $before = $this->cursor($actor, $key, $cursor);
        $rows = $base->when($before, fn (Builder $query) => $query->where('id', '<', $before))
            ->latest('id')->limit(self::SCAN_LIMIT + 1)->get();
        $page = $this->page($actor, $key, $rows, $limit, function (AiChat $row, array $scope) use ($metadata): ?array {
            return $scope['intent'] === $metadata['intent'] && $scope['selector'] === $metadata['selector']
                ? $this->present($row, $scope) : null;
        });

        return ['data' => ['conversation_key' => $key, 'intent' => $metadata['intent'], 'turns' => $page['data']], 'meta' => $page['meta']];
    }

    private function recent(User $actor): Builder
    {
        return AiChat::query()->forTenant()->where('user_id', $actor->id)->where('created_at', '>=', now()->subDays(30));
    }

    private function page(User $actor, string $scope, iterable $rows, int $limit, callable $project): array
    {
        $data = [];
        $last = null;
        $scanned = 0;
        foreach ($rows as $row) {
            if (count($data) >= $limit || $scanned >= self::SCAN_LIMIT) {
                return ['data' => $data, 'meta' => ['next_cursor' => Crypt::encryptString(
                    json_encode([$actor->company_id, $actor->id, $scope, $last], JSON_THROW_ON_ERROR),
                )]];
            }
            $scanned++;
            $last = $row->id;
            $metadata = $this->visible($actor, $row);
            if ($metadata && ($item = $project($row, $metadata)) !== null) {
                $data[] = $item;
            }
        }

        return ['data' => $data, 'meta' => ['next_cursor' => null]];
    }

    private function cursor(User $actor, string $scope, ?string $cursor): ?int
    {
        if ($cursor === null) {
            return null;
        }
        try {
            $parts = json_decode(Crypt::decryptString($cursor), true, 5, JSON_THROW_ON_ERROR);
            if (is_array($parts) && array_is_list($parts) && count($parts) === 4
                && array_slice($parts, 0, 3) === [$actor->company_id, $actor->id, $scope] && is_int($parts[3]) && $parts[3] > 0) {
                return $parts[3];
            }
        } catch (DecryptException|JsonException) {
            // Cursor parsing errors disclose no ownership or position information.
        }
        throw ValidationException::withMessages(['cursor' => 'The cursor is invalid.']);
    }

    private function visible(User $actor, AiChat $row): ?array
    {
        $metadata = $this->open($row);
        if (!$metadata) {
            return null;
        }
        $intent = AiIntent::from($metadata['intent']);
        try {
            $this->facts->authorize($actor, $intent, $metadata['selector']);
        } catch (ModelNotFoundException|HttpResponseException) {
            return null;
        } catch (HttpExceptionInterface $error) {
            if (!in_array($error->getStatusCode(), [403, 404], true)) {
                throw $error;
            }

            return null;
        }

        return $this->visibleSuppliers($intent, $metadata['selector'], $metadata['facts']) ? $metadata : null;
    }

    private function visibleSuppliers(AiIntent $intent, array $selector, array $facts): bool
    {
        return $intent !== AiIntent::Recommendation
            || $this->facts->suppliersVisible($selector['part_id'], array_column($facts['proposals'] ?? [], 'supplier_id'));
    }

    private function seal(int $company, int $user, string $key, string $question, AiIntent $intent, array $selector,
        string $locale, ?string $outcome = null, array $facts = []): array
    {
        return ['version' => 1, 'payload' => Crypt::encryptString(json_encode([
            'binding' => [$company, $user, $key, hash('sha256', $question)],
            'intent' => $intent->value, 'selector' => $selector, 'locale' => $locale, 'outcome' => $outcome, 'facts' => $facts,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))];
    }

    private function open(AiChat $row): ?array
    {
        $scope = $row->access_scope;
        if (($scope['version'] ?? null) !== 1 || !is_string($scope['payload'] ?? null) || strlen($scope['payload']) > 16384
            || AiChatStatus::tryFrom((string) $row->getRawOriginal('status')) === null) {
            return null;
        }
        try {
            $metadata = json_decode(Crypt::decryptString($scope['payload']), true, 12, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }
        if (!is_array($metadata) || ($metadata['binding'] ?? null) !== [
            $row->company_id, $row->user_id, $row->conversation_key, hash('sha256', $row->question),
        ] || !is_string($metadata['intent'] ?? null) || !($intent = AiIntent::tryFrom($metadata['intent']))
            || ($metadata['selector']['warehouse_id'] ?? null) !== $row->warehouse_id
            || !is_int($metadata['selector'][$intent->subject()] ?? null) || !in_array($metadata['locale'] ?? null, ['en', 'ar'], true)
            || !is_array($metadata['facts'] ?? null) || ($row->status === AiChatStatus::Completed
                && !in_array($metadata['outcome'] ?? null, ['answered', 'facts_only', 'insufficient_data'], true))) {
            return null;
        }

        return $metadata;
    }

    private function present(AiChat $row, array $metadata): array
    {
        $status = $row->status;
        if ($status === AiChatStatus::Pending && $row->created_at->lt(now()->subSeconds(self::GENERATION_TTL))) {
            $status = AiChatStatus::Failed;
        }
        $intent = AiIntent::from($metadata['intent']);
        $locale = $metadata['locale'];
        $selector = $metadata['selector'];
        $completed = $status === AiChatStatus::Completed;
        $facts = $completed ? $metadata['facts'] : [];
        $references = [];
        if ($completed) {
            $references[] = ['type' => $intent->value, ...$selector, ...array_intersect_key($facts, array_flip(['since', 'until', 'forecast_start']))];
            foreach ($facts['proposals'] ?? [] as $proposal) {
                $references[] = ['type' => 'supplier', 'supplier_id' => $proposal['supplier_id']];
            }
        }
        $outcome = $completed ? $metadata['outcome'] : null;

        return [
            'id' => $row->id, 'conversation_key' => $row->conversation_key, 'intent' => $intent->value, 'locale' => $locale,
            'status' => $status->value, 'outcome' => $outcome, 'question' => $row->question,
            'answer' => $completed ? AiAnswer::render($intent, $locale, $facts, $outcome) : null,
            'facts' => array_map(fn ($key, $value) => ['key' => $key, 'value' => $value], array_keys($facts), $facts),
            'references' => $references, 'limitations' => $completed ? AiAnswer::limitations($intent, $locale, $outcome) : [],
            'created_at' => $row->created_at->toISOString(),
        ];
    }

    private function busy(): never
    {
        abort(response()->json(['message' => 'Another assistant request is in progress.', 'code' => 'ai_busy'], 429, ['Retry-After' => 20]));
    }
}
