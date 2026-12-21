# pimcore-jwt-auth-bundle

Stateless JWT authentication for **Pimcore 11** admin users, built on top of [`lexik/jwt-authentication-bundle`](https://github.com/lexik/LexikJWTAuthenticationBundle).

## Features

- `POST /api/login_check` — authenticates native Pimcore admin users and issues a signed JWT
- `GET /.well-known/jwks.json` — serves the RSA public key in JWKS format so downstream services can verify tokens locally without a round-trip to Pimcore
- Stateless `^/api` firewall — verifies `Authorization: Bearer <token>` on every API request
- RS256 algorithm (asymmetric keys); configurable TTL (default 3 hours)
- Only native Pimcore admin users (`Pimcore\Model\User`) are authenticated — not CMF Customer DataObjects

## Requirements

- PHP 8.1+
- Pimcore 11
- `lexik/jwt-authentication-bundle` ^2.20
- Symfony 6.2+

## Installation

### 1. Install via Composer

```bash
composer require yageo/pimcore-jwt-auth-bundle
```

### 2. Generate RSA keys

```bash
mkdir -p config/jwt
openssl genrsa -out config/jwt/private.pem 4096
openssl rsa -pubout -in config/jwt/private.pem -out config/jwt/public.pem
```

Add keys to `.gitignore`:

```gitignore
/config/jwt/*.pem
```

### 3. Environment variables

```dotenv
JWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem
JWT_PUBLIC_KEY=%kernel.project_dir%/config/jwt/public.pem
JWT_PASSPHRASE=
```

`JWT_PASSPHRASE` is empty for unencrypted keys. Set it if you generate the key with `openssl genrsa -aes256 ...`.

### 4. Register bundles (`config/bundles.php`)

```php
return [
    // ...
    Lexik\Bundle\JWTAuthenticationBundle\LexikJWTAuthenticationBundle::class => ['all' => true],
    Yageo\JwtAuthBundle\YageoJwtAuthBundle::class => ['all' => true],
];
```

### 5. Configure Lexik (`config/packages/lexik_jwt_authentication.yaml`)

```yaml
lexik_jwt_authentication:
    secret_key: '%env(resolve:JWT_SECRET_KEY)%'
    public_key: '%env(resolve:JWT_PUBLIC_KEY)%'
    pass_phrase: '%env(JWT_PASSPHRASE)%'
    token_ttl: 10800   # seconds; 3 hours
```

### 6. Configure security (`config/packages/security.yaml`)

```yaml
security:
    password_hashers:
        Yageo\JwtAuthBundle\Security\PimcoreAdminUser:
            id: Yageo\JwtAuthBundle\Security\PimcoreAdminPasswordHasher

    providers:
        # ... your existing providers ...
        pimcore_jwt_admin:
            id: Yageo\JwtAuthBundle\Security\PimcoreAdminUserProvider

    firewalls:
        # ... keep existing firewalls above ...

        # JWT login — must be declared before jwt_api
        jwt_login:
            pattern: ^/api/login
            stateless: true
            provider: pimcore_jwt_admin
            json_login:
                check_path: /api/login_check
                success_handler: lexik_jwt_authentication.handler.authentication_success
                failure_handler: lexik_jwt_authentication.handler.authentication_failure

        # JWT API — verifies Bearer tokens on all other /api routes
        jwt_api:
            pattern: ^/api
            stateless: true
            provider: pimcore_jwt_admin
            jwt: ~

        # ... your catch-all firewall ...

    access_control:
        - { path: ^/api/login,        roles: PUBLIC_ACCESS }
        - { path: ^/.well-known/jwks, roles: PUBLIC_ACCESS }
        - { path: ^/api,              roles: IS_AUTHENTICATED_FULLY }
        # ... your existing access_control rules ...
```

Both JWT firewalls must appear **before** any catch-all firewall.

#### How the firewall ordering works

Symfony matches firewalls top-to-bottom and stops at the first match:

- `POST /api/login_check` → matched by `jwt_login` → **public**, issues a token
- `GET  /api/anything`    → not matched by `jwt_login` → matched by `jwt_api` → **requires `Authorization: Bearer <token>`**
- `GET  /.well-known/jwks.json` → matched by neither (outside `^/api`) → falls through to your catch-all, made public via `access_control`

The `jwt_api` firewall therefore protects every request under `^/api` **except** the login endpoint itself, which is deliberately excluded by the narrower `jwt_login` pattern that comes first.

#### The `^/api` pattern is a convention, not a requirement

The bundle only registers two routes: `POST /api/login_check` and `GET /.well-known/jwks.json`. The `^/api` namespace is otherwise empty — it is a **convention for your own controllers**, which will get JWT protection automatically as you add them.

You can apply JWT protection to any Pimcore path by adjusting the firewall pattern and `access_control` rules. Common alternatives:

```yaml
# Protect Pimcore DataHub GraphQL endpoint
firewalls:
    jwt_login:
        pattern: ^/api/login
        # ... same as above ...

    jwt_graphql:
        pattern: ^/pimcore-graphql-webservices
        stateless: true
        provider: pimcore_jwt_admin
        jwt: ~

access_control:
    - { path: ^/api/login,                        roles: PUBLIC_ACCESS }
    - { path: ^/.well-known/jwks,                 roles: PUBLIC_ACCESS }
    - { path: ^/pimcore-graphql-webservices,      roles: IS_AUTHENTICATED_FULLY }
```

```yaml
# Protect multiple disjoint paths
firewalls:
    jwt_login:
        pattern: ^/api/login
        # ... same as above ...

    jwt_protected:
        pattern: ^/(api|graphql|webhooks)
        stateless: true
        provider: pimcore_jwt_admin
        jwt: ~

access_control:
    - { path: ^/api/login,   roles: PUBLIC_ACCESS }
    - { path: ^/.well-known, roles: PUBLIC_ACCESS }
    - { path: ^/api,         roles: IS_AUTHENTICATED_FULLY }
    - { path: ^/graphql,     roles: IS_AUTHENTICATED_FULLY }
    - { path: ^/webhooks,    roles: IS_AUTHENTICATED_FULLY }
```

The only fixed requirement is that `jwt_login` (covering `^/api/login`) is declared **before** any broader firewall that would otherwise intercept the login request.

### 7. Register routes (`config/routes.yaml`)

```yaml
yageo_jwt_auth:
    resource: '@YageoJwtAuthBundle/Resources/config/routes.yaml'

# Explicit route required so the Symfony router does not raise a 404
# before the security firewall can intercept /api/login_check.
# See "How json_login works" below.
api_login_check:
    path: /api/login_check
    methods: [POST]
```

### 8. (Optional) Enable login throttling

Symfony's `login_throttling` limits brute-force attempts on the login endpoint. It requires `symfony/rate-limiter`, which is **not** installed by this bundle automatically.

```bash
composer require symfony/rate-limiter
```

Then add `login_throttling` to the `jwt_login` firewall in `config/packages/security.yaml`:

```yaml
firewalls:
    jwt_login:
        pattern: ^/api/login
        stateless: true
        provider: pimcore_jwt_admin
        json_login:
            check_path: /api/login_check
            success_handler: lexik_jwt_authentication.handler.authentication_success
            failure_handler: lexik_jwt_authentication.handler.authentication_failure
        login_throttling:
            max_attempts: 5       # per minute per IP+username pair
            interval: '1 minute'
```

If you skip this step the rest of the bundle works normally; only brute-force protection is absent.

#### Logins relayed by a proxy

Symfony counts attempts per client address. When a proxy relays the logins, every attempt arrives from the proxy's address, so all its clients share one counter and a few failed attempts lock all of them out. List the proxy's address in `JWT_LOGIN_TRUSTED_PROXIES`, comma-separated, CIDR ranges allowed:

```bash
JWT_LOGIN_TRUSTED_PROXIES=192.0.2.10
```

A login from a listed address is then counted against the client the proxy names in `X-Forwarded-For`: the entry left of the proxy's rightmost entry. Logins from any other address are counted as before, and nothing outside the `jwt_login` throttling reads the setting. Leave it unset when no proxy relays the logins. A firewall without `login_throttling` ignores it.

**Set it only when a load balancer or another hop stands between the proxy and your web server.** That hop must append the proxy's address to `X-Forwarded-For`, and the web server must take the client address from that header. If the proxy connects to the web server directly, leave the setting unset. Nothing appends the proxy's address then, so a client can write it into the header itself and choose the address that its attempts are counted against.

## Usage

### Obtain a token

```bash
curl -s -X POST https://your-pimcore-host/api/login_check \
  -H 'Content-Type: application/json' \
  -d '{"username":"admin","password":"secret"}' | jq .
```

Success (`200 OK`):

```json
{"token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9..."}
```

Failure (`401 Unauthorized`):

```json
{"code": 401, "message": "Invalid credentials."}
```

### Call a protected endpoint

```bash
curl -s https://your-pimcore-host/api/some-endpoint \
  -H "Authorization: Bearer $TOKEN"
```

Tokens are valid for 3 hours (configurable via `token_ttl`). After expiry, re-authenticate.

### Inspect the public key (JWKS)

```bash
curl -s https://your-pimcore-host/.well-known/jwks.json | jq .
```

```json
{
  "keys": [{
    "kty": "RSA",
    "use": "sig",
    "alg": "RS256",
    "kid": "1",
    "n": "<base64url modulus>",
    "e": "AQAB"
  }]
}
```

The response carries `Cache-Control: public, max-age=3600`. Downstream services should cache it and refresh on miss.

## Client integration examples

### TypeScript

Install the [`jose`](https://github.com/panva/jose) library for JWKS fetching and token verification:

```bash
npm install jose
```

**Token store and login helper:**

```typescript
// In-memory token store. For production consider an httpOnly cookie instead.
let _token: string | null = null;
let _expMs: number = 0;

export function getToken(): string | null {
    return _token && Date.now() < _expMs ? _token : null;
}

export function clearToken(): void {
    _token = null;
    _expMs = 0;
}

export async function login(
    pimcoreHost: string,
    username: string,
    password: string,
): Promise<void> {
    const res = await fetch(`${pimcoreHost}/api/login_check`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ username, password }),
    });
    if (!res.ok) throw new Error(`Login failed: ${res.status}`);
    const { token } = (await res.json()) as { token: string };
    // Decode the payload to read exp — no signature verification needed client-side.
    const payload = JSON.parse(atob(token.split('.')[1]));
    _token = token;
    _expMs = payload.exp * 1000;
}
```

**Making authenticated requests:**

```typescript
import { getToken, clearToken, login } from './auth';

async function apiFetch(url: string, options: RequestInit = {}): Promise<Response> {
    const token = getToken();
    const res = await fetch(url, {
        ...options,
        headers: {
            ...options.headers,
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
    });
    if (res.status === 401) {
        clearToken(); // token expired or invalid — trigger re-authentication
    }
    return res;
}
```

**Verifying a token server-side** (e.g. in middleware or a route handler):

```typescript
import { createRemoteJWKSet, jwtVerify } from 'jose';

const JWKS = createRemoteJWKSet(
    new URL('https://your-pimcore-host/.well-known/jwks.json'),
);

export async function verifyPimcoreToken(token: string): Promise<{ username: string; roles: string[] }> {
    const { payload } = await jwtVerify(token, JWKS, { algorithms: ['RS256'] });
    return {
        username: payload.username as string,
        roles: (payload.roles as string[]) ?? [],
    };
}
```

`createRemoteJWKSet` fetches and caches the JWKS automatically, respecting the `Cache-Control: max-age=3600` header returned by the bundle.

---

### Rust

Add to `Cargo.toml` (`reqwest` and `serde_json` are assumed to be present):

```toml
jsonwebtoken = "9"
```

**JWKS fetching and JWT verification:**

```rust
use jsonwebtoken::{decode, Algorithm, DecodingKey, Validation};
use serde::{Deserialize, Serialize};
use std::sync::Arc;
use tokio::sync::RwLock;

#[derive(Debug, Serialize, Deserialize)]
pub struct Claims {
    pub username: String,
    pub roles: Vec<String>,
    pub exp: i64,
    pub iat: i64,
}

#[derive(Clone)]
struct CachedKey {
    n: String,
    e: String,
}

pub struct JwtVerifier {
    jwks_url: String,
    cached: Arc<RwLock<Option<CachedKey>>>,
}

impl JwtVerifier {
    pub fn new(jwks_url: impl Into<String>) -> Self {
        Self {
            jwks_url: jwks_url.into(),
            cached: Arc::new(RwLock::new(None)),
        }
    }

    async fn fetch_key(&self) -> anyhow::Result<CachedKey> {
        #[derive(Deserialize)]
        struct Jwk { n: String, e: String }
        #[derive(Deserialize)]
        struct Jwks { keys: Vec<Jwk> }

        let jwks: Jwks = reqwest::get(&self.jwks_url).await?.json().await?;
        let key = jwks.keys.into_iter().next().ok_or_else(|| anyhow::anyhow!("empty JWKS"))?;
        Ok(CachedKey { n: key.n, e: key.e })
    }

    pub async fn verify(&self, token: &str) -> anyhow::Result<Claims> {
        let cached = self.cached.read().await.clone();
        let key = match cached {
            Some(k) => k,
            None => {
                let k = self.fetch_key().await?;
                *self.cached.write().await = Some(k.clone());
                k
            }
        };

        let decoding_key = DecodingKey::from_rsa_components(&key.n, &key.e)?;
        let mut validation = Validation::new(Algorithm::RS256);
        validation.set_required_spec_claims(&["exp", "iat", "username"]);

        let data = decode::<Claims>(token, &decoding_key, &validation)
            .map_err(|e| anyhow::anyhow!("invalid token: {e}"))?;
        Ok(data.claims)
    }

    /// Call after receiving a 401 to force a JWKS refresh on the next verify() call.
    pub async fn invalidate_cache(&self) {
        *self.cached.write().await = None;
    }
}
```

The JWKS is fetched on first use and cached in memory. Call `invalidate_cache()` after a 401 response to force a refresh on the next request, which handles key rotation without a process restart.

---

## How json_login works with Pimcore's ChainRouter

Pimcore uses Symfony CMF's `ChainRouter`. The Symfony router raises `ResourceNotFoundException` for unknown paths at kernel event priority 32 — **before** the security firewall at priority 8. This means if `/api/login_check` is not a registered route, the request 404s before `json_login` can intercept it.

The `api_login_check` route declaration in `routes.yaml` solves this: the route is registered so routing succeeds, but it has no controller — `json_login` intercepts the request at the firewall level and it never reaches a controller.

## Internal classes

| Class | Purpose |
|-------|---------|
| `Security\PimcoreAdminUser` | `UserInterface` + `PasswordAuthenticatedUserInterface` wrapper around `Pimcore\Model\User`. Exposes username, password hash, and roles (`ROLE_USER`; admins also get `ROLE_ADMIN`). |
| `Security\PimcoreAdminUserProvider` | `UserProviderInterface` that loads users by name via `Pimcore\Model\User::getByName()`. Inactive accounts are rejected with `UserNotFoundException`. |
| `Security\PimcoreAdminPasswordHasher` | Custom `PasswordHasherInterface` that replicates Pimcore's password pre-processing. Pimcore bcrypt-hashes `md5("$username:pimcore:$plainPassword")` rather than the plain password directly. `PimcoreAdminUser::getPassword()` returns the stored hash prefixed with the username and a NUL separator (`"$username\0$bcryptHash"`); this hasher splits that value to reconstruct the pre-processed input and calls `password_verify()`. Must be wired via `id:` in `password_hashers` — using `algorithm: auto` bypasses it entirely and breaks login. |
| `Controller\JwksController` | Serves `/.well-known/jwks.json`. Reads the PEM public key, extracts RSA modulus and exponent via OpenSSL, returns RFC 7518 §6.3-compliant JSON. |

## Known limitations

- **RS256 only** — HS256 and other algorithms are not supported.
- **Native Pimcore admin users only** — CMF Customer DataObjects are not authenticated by this bundle.
- **No zero-downtime key rotation** — `kid` is hardcoded to `"1"`; serving old and new keys simultaneously is not supported (see Key rotation below).
- **No automatic password rehashing** — `PimcoreAdminPasswordHasher::needsRehash()` always returns `false`. If Pimcore changes its internal password hashing algorithm, existing hashes will not be migrated on login; a bundle update would be required.

## Key rotation

1. Generate a new key pair (step 2 above).
2. Deploy new keys to all application instances.
3. Pimcore immediately stops signing tokens with the old key; any new login produces a token signed with the new key.
4. Downstream services cache the JWKS for up to 1 hour (`Cache-Control: max-age=3600`). During that window they will still accept tokens signed with the old key — because `kid` is hardcoded to `"1"`, they cannot detect the key change automatically. Plan the rotation window accordingly, or flush downstream JWKS caches manually after deploying new keys.

> Note: `kid` is hardcoded to `"1"`. Zero-downtime rotation (serving both old and new key simultaneously) is not supported in the current implementation.

## Graceful degradation

The bundle is designed to not crash the application when RSA keys are missing. This
allows you to install and deploy the bundle before generating keys:

- **Container compilation / cache warmup** — succeeds without key files. The env vars
  (`JWT_SECRET_KEY`, `JWT_PUBLIC_KEY`) resolve to file paths at compile time; the files
  themselves are only read at runtime.
- **`GET /.well-known/jwks.json`** — returns `503 Service Unavailable` with a JSON error
  body and logs the problem via the application logger. No stack trace is exposed.
- **`POST /api/login_check`** — Lexik returns `500` because it cannot read the private
  key to sign a token. This is expected; generate keys to resolve.
- **`GET /api/*`** — Lexik returns `401` because it cannot verify the Bearer token
  signature without the public key.

Once you generate the keys and clear the cache, all endpoints work immediately without
a pod restart (PHP-FPM reads the key files on each request).

## Troubleshooting

| Symptom | Likely cause | Fix |
|---------|-------------|-----|
| `POST /api/login_check` → 404 | `api_login_check` route missing, or route cache stale | Add the route; clear and warm Symfony cache |
| `POST /api/login_check` → 500 "No password hasher" | `password_hashers` missing or misconfigured in `security.yaml` | Use `id: Yageo\JwtAuthBundle\Security\PimcoreAdminPasswordHasher` — not `algorithm: auto` |
| `POST /api/login_check` → 401 with correct credentials | `algorithm: auto` used instead of `id:` in `password_hashers` | Replace with `id: Yageo\JwtAuthBundle\Security\PimcoreAdminPasswordHasher` (see step 6) |
| `POST /api/login_check` → 401 "Invalid credentials" | Wrong credentials or inactive user | Verify credentials and user status in Pimcore Admin |
| `GET /.well-known/jwks.json` → 503 | PEM file missing or wrong path | Generate keys (step 2); check `JWT_PUBLIC_KEY` env var and file permissions |
| `GET /api/*` → 401 "Expired JWT Token" | Token TTL exceeded | Re-authenticate |
| `GET /api/*` → 401 "Invalid JWT Token" | Key mismatch after rotation | Re-authenticate; flush downstream JWKS caches if tokens still rejected |

## Development

```bash
composer install
composer test      # PHPUnit
composer lint      # PHP CS Fixer (dry-run) + PHPStan
composer cs:fix    # auto-fix code style
composer md        # phpmd complexity report (informational only)
composer ci        # lint + test — run this before opening a PR
```

See [CONTRIBUTING.md](CONTRIBUTING.md) for the full contributor guide.

## License

[GPL-3.0-or-later](https://www.gnu.org/licenses/gpl-3.0.html)
