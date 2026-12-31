<?php

namespace App\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AuthService
{
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * @param  array{email: string, password: string, remember?: bool}  $credentials
     */
    public function login(array $credentials): User
    {
        $email = $credentials['email'];
        $password = $credentials['password'];
        $remember = $credentials['remember'] ?? false;

        $user = $this->userRepository->findByEmail($email);

        // User does not exist or email case mismatch
        if ($user === null || $user->email !== $email) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'Web login failed for '.$email,
                logName: 'auth',
                properties: [
                    'email' => $email,
                    'reason' => 'invalid_user',
                ],
                status: 'failed',
                errorMessage: 'Invalid credentials',
                source: 'web',
            );

            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        // User exists but is inactive
        if (! $user->is_active) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'Web login failed for '.$email,
                logName: 'auth',
                user: $user,
                properties: [
                    'email' => $email,
                    'reason' => 'inactive_account',
                ],
                status: 'failed',
                errorMessage: 'User account is inactive',
                source: 'web',
            );

            throw ValidationException::withMessages([
                'email' => ['Your account is inactive. Please contact the administrator.'],
            ]);
        }

        if (in_array(strtolower((string) $user->role), ['salesmen', 'director'], true)) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'Web login denied for '.$user->role.' '.$email,
                logName: 'auth',
                user: $user,
                properties: [
                    'email' => $email,
                    'role' => $user->role,
                    'reason' => 'role_web_login_not_allowed',
                ],
                status: 'failed',
                errorMessage: 'This role is not allowed to log in to the admin portal.',
                source: 'web',
            );

            throw ValidationException::withMessages([
                'email' => [
                    'You are not allowed to log in to the admin portal. Please use the mobile app.',
                ],
            ]);
        }

        // User's role must have at least one permission
        // Super Admin does not require assigned permissions.
        // Other roles must have at least one permission.
        $isSuperAdmin = strtolower(trim((string) $user->role)) === 'super admin';

        if (
            ! $isSuperAdmin &&
            (
                ! $user->role_id ||
                ! Role::query()
                    ->whereKey($user->role_id)
                    ->whereHas('permissions')
                    ->exists()
            )
        ) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'Web login denied for user without permissions '.$user->email,
                logName: 'auth',
                user: $user,
                properties: [
                    'email' => $user->email,
                    'role_id' => $user->role_id,
                    'reason' => 'no_permissions',
                ],
                status: 'failed',
                errorMessage: 'User role has no permissions',
                source: 'web',
            );

            throw ValidationException::withMessages([
                'email' => [
                    'You are not allowed to log in because no permissions have been assigned to your role. Please contact the administrator.',
                ],
            ]);
        }

        if (! Auth::attempt(
            [
                'email' => $email,
                'password' => $password,
                'is_active' => true,
            ],
            $remember
        )) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'Web login failed for '.$email,
                logName: 'auth',
                user: $user,
                properties: [
                    'email' => $email,
                    'reason' => 'bad_password',
                ],
                status: 'failed',
                errorMessage: 'Invalid password',
                source: 'web',
            );

            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        /** @var User $authenticatedUser */
        $authenticatedUser = Auth::user();

        if ($authenticatedUser->email !== $email) {
            Auth::logout();

            $this->activityLogger->log(
                event: 'login_failed',
                description: 'Web login failed for '.$email,
                logName: 'auth',
                properties: [
                    'email' => $email,
                    'reason' => 'case_mismatch',
                ],
                status: 'failed',
                errorMessage: 'Invalid credentials',
                source: 'web',
            );

            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        $this->userRepository->updateLastLogin($authenticatedUser);

        $this->activityLogger->log(
            event: 'login',
            description: 'User logged in via web portal',
            logName: 'auth',
            user: $authenticatedUser,
            properties: ['remember' => (bool) $remember],
            source: 'web',
        );

        return $authenticatedUser;
    }

    public function logout(): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user) {
            $this->activityLogger->log(
                event: 'logout',
                description: 'User logged out of web portal',
                logName: 'auth',
                user: $user,
                source: 'web',
            );
        }

        Auth::logout();
    }

    public function AppLogin(array $credentials): array
    {
        $user = $this->userRepository
            ->findByEmail($credentials['email']);
        // dd($credentials);

        // 1. User not found or email case mismatch
        if (! $user || $user->email !== $credentials['email']) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'API login failed for '.$credentials['email'],
                logName: 'auth',
                properties: ['email' => $credentials['email'], 'reason' => 'not_found'],
                status: 'failed',
                errorMessage: 'User not found',
                source: 'api',
            );

            throw ValidationException::withMessages([
                'identifier' => [
                    'These credentials do not match our records.',
                ],
            ]);
        }

        // 2. User account inactive
        if (! $user->is_active) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'API login failed for inactive user '.$user->email,
                logName: 'auth',
                user: $user,
                properties: ['reason' => 'inactive'],
                status: 'failed',
                errorMessage: 'Account deactivated',
                source: 'api',
            );

            throw ValidationException::withMessages([
                'identifier' => [
                    'Your account has been deactivated. Please contact an administrator.',
                ],
            ]);
        }

        // 3. User must be a salesman
        if (! in_array($user->role, ['SalesMen', 'Director'])) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'API login denied for role '.$user->role,
                logName: 'auth',
                user: $user,
                properties: ['reason' => 'role_not_allowed', 'role' => $user->role],
                status: 'failed',
                errorMessage: 'Role not allowed for mobile app',
                source: 'api',
            );

            throw new HttpException(
                403,
                'This account is not allowed to access the mobile application.'
            );
        }

        // 4. Salesman profile must exist
        if ($user->role === 'SalesMen') {

            if (! $user->salesman) {
                throw new HttpException(
                    403,
                    'This account is not registered as a salesman.'
                );
            }

            if (! $user->salesman->is_active) {
                throw ValidationException::withMessages([
                    'identifier' => [
                        'Your salesman profile is not active. Please contact an administrator.',
                    ],
                ]);
            }
        }

        // 6. Password validation
        if (! Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ])) {
            $this->activityLogger->log(
                event: 'login_failed',
                description: 'API login failed for '.$user->email,
                logName: 'auth',
                user: $user,
                properties: ['reason' => 'bad_password'],
                status: 'failed',
                errorMessage: 'Invalid password',
                source: 'api',
            );

            throw ValidationException::withMessages([
                'identifier' => [
                    'These credentials do not match our records.',
                ],
            ]);
        }

        $authenticatedUser = Auth::user();

        if ($authenticatedUser->email !== $credentials['email']) {
            Auth::logout();

            $this->activityLogger->log(
                event: 'login_failed',
                description: 'API login failed for '.$credentials['email'],
                logName: 'auth',
                user: $authenticatedUser,
                properties: ['reason' => 'case_mismatch'],
                status: 'failed',
                errorMessage: 'Invalid credentials',
                source: 'api',
            );

            throw ValidationException::withMessages([
                'identifier' => [
                    'These credentials do not match our records.',
                ],
            ]);
        }

        // Save FCM Token
        if (! empty($credentials['fcm_token'])) {

            $authenticatedUser->fcm_token = $credentials['fcm_token'];

            $authenticatedUser->save();

            // dd($authenticatedUser->fresh()->fcm_token);

        }

        // Remove old Passport tokens
        $authenticatedUser->tokens()->delete();

        // Create Passport access token
        $token = $authenticatedUser->createToken('Salesman Tracker')->accessToken;

        $this->userRepository->updateLastLogin($authenticatedUser);

        $this->activityLogger->log(
            event: 'login',
            description: 'User logged in via mobile API',
            logName: 'auth',
            user: $authenticatedUser,
            properties: [
                'has_fcm_token' => ! empty($credentials['fcm_token']),
            ],
            source: 'api',
        );

        return [
            'status' => true,
            'message' => 'Login successful.',
            'result' => [
                'access_token' => $token,
                'token_type' => 'Bearer',
                'id' => $authenticatedUser->id,
                'name' => $authenticatedUser->name,
                'email' => $authenticatedUser->email,
                'phone' => $authenticatedUser->phone,
                'role' => $authenticatedUser->role,
                'country_id' => $authenticatedUser->country_id,
                'branch_id' => $authenticatedUser->branch_id,
                'branch_ids' => $authenticatedUser->assignedBranchIds(),
            ],
        ];
    }

    public function AppLogout(User $user): array
    {
        $this->activityLogger->log(
            event: 'logout',
            description: 'User logged out of mobile API',
            logName: 'auth',
            user: $user,
            source: 'api',
        );

        $user->token()->revoke();

        return [
            'status' => true,
            'message' => 'Logout successfull.',
        ];
    }
}
