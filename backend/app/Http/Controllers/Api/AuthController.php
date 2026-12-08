<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\RegisterCompanyRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\PasswordChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
class AuthController extends Controller
{
    public function __construct(private readonly AuthService $service) {}
    public function register(RegisterCompanyRequest $request): JsonResponse
    {
        abort_if(Auth::guard('web')->check(), 409, 'Log out first.');
        $user = $this->service->register($request->validated());
        return response()->json(['message'=>'Company registered. Awaiting approval.','data'=>new UserResource($user)],201);
    }
    public function login(LoginRequest $request): JsonResponse
    {
        abort_if(Auth::guard('web')->check(), 409, 'Already authenticated.');
        $user = $this->service->login($request, $request->validated());
        return response()->json(['message'=>'Logged in.','data'=>new UserResource($user)]);
    }
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('company'));
    }
    public function logout(Request $request): JsonResponse
    {
        $this->service->logout($request);
        return response()->json(['message'=>'Logged out.']);
    }

    public function password(ChangePasswordRequest $request, PasswordChangeService $passwords): Response
    {
        $passwords->change($request, $request->validated());

        return response()->noContent();
    }
}
