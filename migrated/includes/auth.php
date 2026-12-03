<?php
/**
 * MedCare CRM - Authentication & Multi-Tenant Helpers (PHP 8.3)
 *
 * A successful login issues a JSON Web Token (config/jwt.php), kept in an
 * HttpOnly cookie. Every protected page calls require_login(). The user and the
 * tenant are read from the verified token only; no PHP session is used.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/jwt.php';

// Fixed here so that PHP 8.3 (default cost 10) and 8.4+ (default cost 12) behave the same,
// and so that existing cost-12 hashes are not rehashed to a weaker cost.
const AUTH_HASH_ALGO    = PASSWORD_BCRYPT;
const AUTH_HASH_OPTIONS = ['cost' => 12];

// Pages that depend on the signed-in user must not be cached, or they could be shown after logout.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Cache-Control: no-store, private');
}

/**
 * Verifies credentials and, on success, issues a token cookie.
 *
 * The user lookup cannot be scoped by tenant because the tenant is not known until login
 * succeeds; usernames are globally unique (uq_username).
 *
 * @throws RuntimeException if the database connection cannot be established,
 *                          or the token cannot be issued.
 */
function authenticate_user(string $username, #[\SensitiveParameter] string $password): bool
{
    // Bcrypt cannot hash NUL bytes.
    if (str_contains($password, "\0")) {
        return false;
    }

    $user = db_fetch_one(db_query(
        'SELECT id, tenant_id, username, password_hash, full_name, role
           FROM users
          WHERE username = ? AND is_active = 1
          LIMIT 1',
        [$username]
    ));

    if ($user === null) {
        // Spend comparable time on unknown usernames, so timing does not reveal which accounts exist.
        password_hash($password, AUTH_HASH_ALGO, AUTH_HASH_OPTIONS);

        return false;
    }

    $hash = (string) $user['password_hash'];

    if (!password_verify($password, $hash)) {
        return false;
    }

    $userId   = (int) $user['id'];
    $tenantId = (int) $user['tenant_id'];

    if (password_needs_rehash($hash, AUTH_HASH_ALGO, AUTH_HASH_OPTIONS)) {
        db_query(
            'UPDATE users SET password_hash = ? WHERE id = ? AND tenant_id = ?',
            [password_hash($password, AUTH_HASH_ALGO, AUTH_HASH_OPTIONS), $userId, $tenantId]
        );
    }

    db_query(
        'UPDATE users SET last_login = NOW() WHERE id = ? AND tenant_id = ?',
        [$userId, $tenantId]
    );

    jwt_set_cookie(jwt_issue([
        'sub'       => (string) $userId,
        'tenant_id' => $tenantId,
        'username'  => (string) $user['username'],
        'full_name' => (string) $user['full_name'],
        'role'      => (string) $user['role'],
    ]));

    return true;
}

/**
 * Returns the claims of the current request's token.
 *
 * @return array<string, mixed>|null Null unless the token is valid and names a user and a tenant.
 */
function auth_claims(): ?array
{
    $token = jwt_cookie_token();

    if ($token === null) {
        return null;
    }

    $claims = jwt_verify($token);

    if ($claims === null || (int) ($claims['sub'] ?? 0) <= 0 || (int) ($claims['tenant_id'] ?? 0) <= 0) {
        return null;
    }

    return $claims;
}

function is_logged_in(): bool
{
    return auth_claims() !== null;
}

/**
 * Redirects to the login page unless the request carries a valid token.
 */
function require_login(): void
{
    if (is_logged_in()) {
        return;
    }

    if (jwt_cookie_token() !== null) {
        jwt_clear_cookie();
    }

    header('Location: index.php');
    exit;
}

/**
 * Removes the token cookie from the browser.
 */
function logout_user(): void
{
    jwt_clear_cookie();
}

function current_tenant_id(): int
{
    return (int) (auth_claims()['tenant_id'] ?? 0);
}

function current_user_id(): int
{
    return (int) (auth_claims()['sub'] ?? 0);
}

function current_user_name(): string
{
    return (string) (auth_claims()['full_name'] ?? '');
}

function current_user_role(): string
{
    return (string) (auth_claims()['role'] ?? '');
}
