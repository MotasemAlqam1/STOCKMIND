<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Services\PermissionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Mockery;

class BilingualPartImageTest extends InventoryApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This suite tests real commits on isolated in-memory SQLite.');
        }
        DB::rollBack();
        Storage::fake('part-images');
    }

    public function test_json_names_are_additive_searchable_and_nullable(): void
    {
        $company = $this->operationalCompany();
        $legacy = $this->part($company);
        $category = DB::table('parts')->where('id', $legacy)->value('category_id');
        $this->login($this->account($company));
        $this->send('GET', "/api/company/parts/$legacy")->assertOk()
            ->assertJsonPath('data.name', 'Fixture part')->assertJsonPath('data.name_ar', null)->assertJsonPath('data.image_url', null);
        $record = $this->send('POST', '/api/company/parts', [
            'name' => 'Ceramic brake pad', 'name_ar' => 'وسادة فرامل', 'category_id' => $category,
        ])->assertCreated()->assertJsonPath('data.name_ar', 'وسادة فرامل')->json('data');
        $path = '/api/company/parts/'.$record['id'];
        foreach (['Ceramic', 'فرامل'] as $term) {
            $this->send('GET', '/api/company/parts?'.http_build_query(['search' => $term]))->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $record['id']);
        }
        $this->send('PATCH', $path, ['name_ar' => 'بطانة مكابح'])->assertOk()
            ->assertJsonPath('data.name', 'Ceramic brake pad')->assertJsonPath('data.sku', $record['sku']);
        $this->send('PATCH', $path, ['name' => 'Updated brake pad'])->assertOk()->assertJsonPath('data.name_ar', 'بطانة مكابح');
        $this->send('PATCH', $path, ['name_ar' => null])->assertOk()->assertJsonPath('data.name_ar', null);
        $this->send('PATCH', $path, ['image' => 'legacy.jpg'])->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_private_images_can_be_replaced_removed_and_are_tenant_scoped(): void
    {
        $this->requireGd();
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $part = $this->part($company);
        $path = "/api/company/parts/$part/image";
        $disk = Storage::disk('part-images');
        $this->send('GET', $path)->assertUnauthorized();
        $this->login($admin);
        $first = $this->send('POST', $path, files: ['image' => $this->image('png')])
            ->assertOk()->assertJsonMissingPath('data.image')->json('data.image_url');
        $oldKey = DB::table('parts')->where('id', $part)->value('image');
        $this->assertStringStartsWith("$path?v=", $first);
        $read = $this->send('GET', $first)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $read->headers->get('Cache-Control'));
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($read->streamedContent())[2]);

        $other = $this->operationalCompany();
        $this->login($this->account($other));
        $this->send('GET', $first)->assertNotFound();
        $this->send('POST', $path, files: ['image' => $this->image('jpg')])->assertNotFound();
        $this->send('DELETE', $path)->assertNotFound();
        $manager = $this->account($company, UserRole::WarehouseManager);
        $this->login($manager);
        $this->send('GET', $first)->assertOk();
        $this->send('POST', $path, files: ['image' => $this->image('jpg')])->assertForbidden();
        $this->send('DELETE', $path)->assertForbidden();
        app(PermissionService::class)->revoke($admin, $manager, 'company.parts.view');
        $this->send('GET', $first)->assertForbidden();

        $this->login($admin);
        $next = $this->send('POST', $path, files: ['image' => $this->image('jpg')])->assertOk()->json('data.image_url');
        $this->assertNotSame($first, $next);
        $disk->assertMissing($oldKey);
        $this->send('GET', $next)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->send('POST', $path, files: ['image' => $this->image('webp')])->assertOk();
        $this->send('GET', $path)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertCount(1, $disk->allFiles());
        $this->send('DELETE', $path)->assertOk()->assertJsonPath('data.image_url', null);
        $this->send('GET', $path)->assertNotFound();
        $this->assertSame([], $disk->allFiles());
    }

    public function test_invalid_or_failed_replacement_preserves_the_current_file(): void
    {
        $this->requireGd();
        $company = $this->operationalCompany();
        $part = $this->part($company);
        $path = "/api/company/parts/$part/image";
        $disk = Storage::disk('part-images');
        $this->login($this->account($company));
        $this->send('POST', $path, files: ['image' => $this->image('png')])->assertOk();
        $oldKey = DB::table('parts')->where('id', $part)->value('image');
        foreach ([
            UploadedFile::fake()->createWithContent('bad.png', 'Invalid image'),
            UploadedFile::fake()->createWithContent('image.svg', '<svg/>'),
            UploadedFile::fake()->create('large.png', 2049, 'image/png'),
            $this->image('png', 'incorrect.jpg'),
            $this->image('png', 'wide.png', 2049),
        ] as $invalid) {
            $this->send('POST', $path, files: ['image' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        $failingDisk = Mockery::mock($disk);
        $failingDisk->shouldReceive('put')->once()->andReturn(false);
        Storage::set('part-images', $failingDisk);
        try {
            $this->send('POST', $path, files: ['image' => $this->image('jpg')])->assertStatus(503);
        } finally {
            Storage::set('part-images', $disk);
        }
        $this->assertSame([$oldKey], $disk->allFiles());
        DB::unprepared("CREATE TEMP TRIGGER refuse_image_write BEFORE UPDATE OF image ON parts BEGIN SELECT RAISE(ABORT, 'Test failure'); END");
        $this->send('POST', $path, files: ['image' => $this->image('webp')])->assertServerError();
        $this->assertSame([$oldKey], $disk->allFiles());
        $this->assertDatabaseHas('parts', ['id' => $part, 'image' => $oldKey]);
        $this->send('GET', $path)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_legacy_and_shared_references_cannot_be_served_or_deleted_as_owned(): void
    {
        $this->requireGd();
        $company = $this->operationalCompany();
        $part = $this->part($company);
        $other = $this->part($company);
        $path = "/api/company/parts/$part/image";
        $disk = Storage::disk('part-images');
        $this->login($this->account($company));
        $disk->put('legacy.png', 'Unmanaged bytes');
        DB::table('parts')->where('id', $part)->update(['image' => 'legacy.png']);
        $this->send('GET', $path)->assertNotFound();
        $this->send('POST', $path, files: ['image' => $this->image('png')])->assertOk();
        $disk->assertExists('legacy.png');
        $owned = DB::table('parts')->where('id', $part)->value('image');
        DB::table('parts')->where('id', $other)->update(['image' => $owned]);
        $this->send('GET', "/api/company/parts/$other/image")->assertNotFound();
        $this->send('DELETE', $path)->assertOk();
        $disk->assertExists($owned);
    }

    private function requireGd(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('Enable the bundled PHP GD extension with WebP to test image codecs.');
        }
    }

    private function image(string $type, ?string $name = null, int $width = 12): UploadedFile
    {
        $writer = match ($type) {
            'jpg' => 'imagejpeg',
            'png' => 'imagepng',
            'webp' => 'imagewebp',
        };
        ob_start();
        $writer(imagecreatetruecolor($width, 8));

        return UploadedFile::fake()->createWithContent($name ?? "part.$type", ob_get_clean());
    }
}
