<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\ApiPasswordResetCodeService;
use CareOfID\Domain\Account\LoginService;
use CareOfID\Domain\Account\PasswordResetService;
use CareOfID\Domain\Account\SignupService;
use CareOfID\Domain\Account\UserRepository;
use CareOfID\Domain\Account\VerificationResendService;
use CareOfID\Domain\Account\VerificationService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use PDO;

final class ApiAuthController
{
    public function __construct(
        private LoginService $login,
        private SignupService $signup,
        private VerificationService $verification,
        private VerificationResendService $verificationResend,
        private PasswordResetService $passwordReset,
        private ApiPasswordResetCodeService $passwordResetCodes,
        private UserRepository $users,
        private ApiTokenService $tokens,
        private PDO $database
    ) {
    }

    public function signup(Request $request): Response
    {
        $body = $request->jsonBody();
        $password = $this->string($body, 'password');
        $confirmation = $this->string($body, 'passwordConfirmation');
        if ($password !== $confirmation) {
            return Response::apiError('password_mismatch', 'The password and confirmation do not match.', 422);
        }

        $result = $this->signup->signup(
            $this->string($body, 'email'),
            $password,
            $this->string($body, 'firstName'),
            $this->string($body, 'lastName'),
            $request->clientKey(),
            $request->clientIp,
            $request->userAgent,
            ($body['termsAccepted'] ?? false) === true || ($body['termsAccepted'] ?? null) === 1 || ($body['termsAccepted'] ?? null) === 'true',
            $this->string($body, 'invitationToken')
        );

        if (!$result->accepted) {
            return Response::apiError('signup_rejected', $result->error ?? 'The account could not be created.', 422);
        }

        return Response::apiSuccess([
            'message' => 'If the address can be registered, a verification code has been sent.',
            'nextStep' => 'verify_email',
        ], 202);
    }

    public function verifyEmail(Request $request): Response
    {
        $body = $request->jsonBody();
        $result = $this->verification->verify($this->string($body, 'email'), $this->string($body, 'code'));
        if (!$result->verified) {
            return Response::apiError('verification_failed', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message]);
    }

    public function resendVerification(Request $request): Response
    {
        $body = $request->jsonBody();
        $result = $this->verificationResend->request(
            $this->string($body, 'email'),
            $request->clientKey(),
            $request->clientIp,
            $request->userAgent
        );

        return Response::apiSuccess(['message' => $result->message], 202);
    }

    public function login(Request $request): Response
    {
        $body = $request->jsonBody();
        $result = $this->login->login(
            $this->string($body, 'email'),
            $this->string($body, 'password'),
            $request->clientKey()
        );

        if (!$result->authenticated) {
            $isUnverified = str_contains(strtolower($result->message), 'verify your email');
            return Response::apiError(
                $isUnverified ? 'email_not_verified' : 'invalid_credentials',
                $result->message,
                $isUnverified ? 403 : 401
            );
        }

        $userId = $result->userId ?? 0;
        $tokens = $this->tokens->issueUserPair($userId, $result->sessionVersion ?? 1);
        $identity = $this->users->findSessionState($userId);
        $email = $this->emailForUser($userId);

        return Response::apiSuccess($tokens + [
            'user' => [
                'id' => $userId,
                'email' => $email,
                'emailVerified' => true,
                'accountStatus' => $identity['lifecycle_state'] ?? 'active',
            ],
        ]);
    }

    public function refresh(Request $request): Response
    {
        $body = $request->jsonBody();
        $tokens = $this->tokens->rotateUserRefresh($this->string($body, 'refreshToken'));
        if ($tokens === null) {
            return Response::apiError('invalid_refresh_token', 'The refresh token is invalid or expired. Sign in again.', 401);
        }

        return Response::apiSuccess($tokens);
    }

    public function me(Request $request): Response
    {
        $user = $this->authenticatedUser($request);
        if ($user === null) {
            return Response::apiError('unauthorized', 'A valid bearer access token is required.', 401);
        }

        return Response::apiSuccess(['user' => [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'firstName' => (string) $user['first_name'],
            'lastName' => $user['last_name'],
            'emailVerified' => true,
        ]]);
    }

    public function forgotPassword(Request $request): Response
    {
        $body = $request->jsonBody();
        $result = $this->passwordResetCodes->request(
            $this->string($body, 'email'),
            $request->clientKey(),
            $request->clientIp,
            $request->userAgent
        );

        return Response::apiSuccess(['message' => $result->message], 202);
    }

    public function verifyResetCode(Request $request): Response
    {
        $body = $request->jsonBody();
        $result = $this->passwordResetCodes->verify(
            $this->string($body, 'email'),
            $this->string($body, 'code')
        );
        if ($result === null) {
            return Response::apiError('invalid_reset_code', 'The reset code is invalid or expired. Request a new code.', 422);
        }

        return Response::apiSuccess($result);
    }

    public function resendResetCode(Request $request): Response
    {
        return $this->forgotPassword($request);
    }

    public function resetPassword(Request $request): Response
    {
        $body = $request->jsonBody();
        $result = $this->passwordReset->reset(
            $this->string($body, 'resetToken'),
            $this->string($body, 'password'),
            $this->string($body, 'passwordConfirmation')
        );
        if (!$result->successful) {
            return Response::apiError('password_reset_failed', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message]);
    }

    /** @return array<string, mixed>|null */
    private function authenticatedUser(Request $request): ?array
    {
        $authorization = $request->header('Authorization') ?? '';
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', trim($authorization), $matches) !== 1) {
            return null;
        }

        return $this->tokens->authenticateUser(strtolower($matches[1]));
    }

    /** @param array<string, mixed> $body */
    private function string(array $body, string $key): string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : '';
    }

    private function emailForUser(int $userId): string
    {
        $statement = $this->database->prepare('SELECT email_normalized FROM users WHERE id = :id');
        $statement->execute(['id' => $userId]);
        $email = $statement->fetchColumn();
        return is_string($email) ? $email : '';
    }
}
