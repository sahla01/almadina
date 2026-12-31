<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private AuthService $authService
    ) {}

    public function login(LoginRequest $request)
    {
        return response()->json(
            $this->authService->AppLogin($request->validated())
        );
    }

    public function logout(Request $request)
    {
        return response()->json(
            $this->authService->AppLogout($request->user())
        );
    }
}
