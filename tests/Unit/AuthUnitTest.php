<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AuthUnitTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testAuthCheckReflectsSessionUserId(): void
    {
        $this->assertFalse(Auth::check());

        $_SESSION['user_id'] = 1;
        $_SESSION['role'] = 'admin';
        $this->assertTrue(Auth::check());
    }

    public function testAuthCsrfTokenAndVerification(): void
    {
        $token = Auth::csrfToken();
        $this->assertSame(64, strlen($token));
        $this->assertTrue(Auth::verifyCsrf($token));
        $this->assertFalse(Auth::verifyCsrf('invalid'));
        $this->assertFalse(Auth::verifyCsrf(null));
    }

    public function testAuthLoginRejectsInvalidCredentials(): void
    {
        $this->assertFalse(Auth::login('nonexistent_user_xyz', 'wrongpass'));
        $this->assertFalse(Auth::check());
    }
}
