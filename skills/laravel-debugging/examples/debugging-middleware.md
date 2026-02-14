# Debugging Laravel Middleware

## Scenario

API requests are returning 401 Unauthorized despite valid tokens. Need to debug authentication middleware.

## Prerequisites

- Laravel application with authentication
- Xdebug configured
- Understanding of middleware pipeline

## Step 1: Identify Middleware Stack

**List middleware for route:**
```bash
php artisan route:list --columns=uri,middleware
```

Output:
```
| URI              | Middleware
|-----------------|-------------------------------------------
| api/v1/deals    | api,auth:sanctum,throttle:60,1
```

**Check middleware order:**
```php
app()->make(Kernel::class)->getMiddlewareGroups();
```

## Step 2: Find Middleware Files

```bash
# Find all middleware
find app/Http/Middleware -name "*.php"

# Common authentication middleware
app/Http/Middleware/Authenticate.php
app/Http/Middleware/EnsureEmailIsVerified.php
app/Http/Middleware/RedirectIfAuthenticated.php
```

## Step 3: Understand Middleware Flow

**Request lifecycle:**
1. `Authenticate` middleware
2. `ThrottleRequests` middleware
3. Custom middleware
4. Controller action

## Step 4: Debug Authentication Middleware

Open `app/Http/Middleware/Authenticate.php`:

```php
class Authenticate extends Middleware
{
    protected function redirectTo($request)
    {
        if (!$request->expectsJson()) {
            return route('login');
        }
    }

    public function handle($request, Closure $next, ...$guards)
    {
        // ← Breakpoint 1: Before auth check
        $guard = $this->authenticate($request, $guards);

        // ← Breakpoint 2: After auth check
        return $next($request);
    }

    protected function authenticate($request, array $guards)
    {
        if (empty($guards)) {
            $guards = [null];
        }

        foreach ($guards as $guard) {
            // ← Breakpoint 3: Inside guard loop
            if ($this->auth->guard($guard)->check()) {
                return $this->auth->shouldUse($guard);
            }
        }

        // ← Breakpoint 4: Auth failed
        $this->unauthenticated($request, $guards);
    }
}
```

## Step 5: Set Breakpoints

Set breakpoints at:
1. **Line 20** - Start of `handle()` method
2. **Line 27** - After `authenticate()` call
3. **Line 38** - Inside `authenticate()` guard check
4. **Line 48** - Inside `unauthenticated()` call

## Step 6: Start Debugging

Use "Laravel HTTP Request" configuration in VS Code.

**Make request:**
```bash
curl -X GET http://localhost:8000/api/v1/deals \
  -H "Authorization: Bearer {token}"
```

## Step 7: Inspect at Breakpoint 1

**Debug Console:**

```php
# Check request details
$request->path()
# Result: "api/v1/deals"

$request->wantsJson()
# Result: true

$request->bearerToken()
# Result: "eyJ0eXAiOiJKV1QiLCJhbGc..."

# Check guards parameter
$guards
# Result: ["sanctum"]

# Current time
now()
# Result: 2024-01-15 10:30:45
```

**Variables Panel:**
- `$request` - Full request object
- `$guards` - Array of guard names

## Step 8: Step Through Authentication

Press **F11** (Step Into) to enter `authenticate()` method.

**At breakpoint 3 (guard loop):**

```php
# Check guard name
$guard
# Result: "sanctum"

# Check if guard exists
$this->auth->guard($guard)
# Result: Sanctum guard instance

# Check if authenticated
$this->auth->guard($guard)->check()
# Result: false ← This is the problem!

# Check user
$this->auth->guard($guard)->user()
# Result: null
```

## Step 9: Debug Sanctum Authentication

**Check token validity:**

```php
# Get token from request
$token = $request->bearerToken();

# Find token in database
use Laravel\Sanctum\PersonalAccessToken;
$accessToken = PersonalAccessToken::findToken($token);

$accessToken
# Result: null ← Token not found!

# Check if token exists in DB
PersonalAccessToken::where('token', hash('sha256', $token))->first()
# Result: null
```

**Check token expiration:**

```php
$accessToken->expires_at
# Result: 2024-01-01 00:00:00 ← Expired!

$accessToken->expires_at->isPast()
# Result: true
```

## Step 10: Debug Custom Middleware

**Create custom middleware:**
```bash
php artisan make:middleware LogRequestDetails
```

```php
public function handle(Request $request, Closure $next)
{
    // ← Breakpoint: Before logging
    Log::info('Incoming request', [
        'path' => $request->path(),
        'ip' => $request->ip(),
        'user_agent' => $request->userAgent(),
        'auth_check' => Auth::check(),
        'auth_id' => Auth::id(),
    ]);

    // ← Breakpoint: After logging
    return $next($request);
}
```

**Register in `app/Http/Kernel.php`:**
```php
protected $middlewareGroups = [
    'api' => [
        \App\Http\Middleware\LogRequestDetails::class,
        // ... other middleware
    ],
];
```

## Common Middleware Issues

### Issue 1: Wrong Guard

**Symptoms:** `Auth::check()` returns false

**Debug:**
```php
# Check current guard
Auth::getDefaultDriver()
# Result: "web"

# But route expects "sanctum"
```

**Fix:** Set correct guard in middleware or controller:
```php
Auth::guard('sanctum')->check()
```

### Issue 2: Middleware Order

**Symptoms:** Authentication works but other middleware fails

**Debug:**
```php
# Get middleware priority
app()->make(Kernel::class)->getMiddlewarePriority();

# Check execution order
# See: app/Http/Kernel.php
```

**Fix:** Reorder middleware in `$middlewarePriority`.

### Issue 3: Terminable Middleware

**Symptoms:** Code runs after response sent

**Debug:**
```php
class LogResponseTime extends Middleware implements TerminableMiddleware
{
    public function handle($request, Closure $next)
    {
        $request->startTime = microtime(true);
        return $next($request);
    }

    public function terminate($request, $response)
    {
        // ← Breakpoint: After response sent
        $duration = microtime(true) - $request->startTime;
        Log::info('Request duration: ' . $duration);
    }
}
```

### Issue 4: Route Middleware Excluded

**Symptoms:** Middleware not applied to specific routes

**Debug:**
```php
# Check route middleware
Route::currentMiddleware()
# Result: ["api", "auth:sanctum"]

# Check if middleware is excluded
$except = ['api/health', 'api/ping'];
```

**Fix:** Remove from `$middlewareAliases` or route definition.

### Issue 5: Cache Middleware

**Symptoms:** Old middleware code runs

**Debug:**
```bash
# Clear middleware cache
php artisan optimize:clear
```

## Advanced Middleware Debugging

### Middleware Parameters

**Define middleware with parameter:**
```php
public function handle($request, Closure $next, $role)
{
    // ← Breakpoint: Check role
    if (!$request->user()->hasRole($role)) {
        abort(403);
    }

    return $next($request);
}
```

**Apply to route:**
```php
Route::get('/admin', [AdminDashboard::class])
    ->middleware('role:admin');
```

**Debug:**
```php
$role
# Result: "admin"

$request->user()->hasRole($role)
# Result: false
```

### Conditional Middleware

```php
public function handle($request, Closure $next)
{
    // ← Breakpoint: Check condition
    if ($request->is('api/*')) {
        // API-specific logic
    }

    if ($request->user()?->isAdmin()) {
        // Admin-specific logic
    }

    return $next($request);
}
```

### Middleware Groups

**Define group in `Kernel.php`:**
```php
protected $middlewareGroups = [
    'api:v1' => [
        'throttle:60,1',
        'auth:sanctum',
        'force-json',
    ],
];
```

**Use on routes:**
```php
Route::middleware('api:v1')->group(function () {
    // Routes
});
```

**Debug middleware stack:**
```php
# Get all middleware for route
$kernel = app()->make(Kernel::class);
$route = Route::current();
$middleware = $kernel->getMiddlewareForRequest($request);

# Inspect
collect($middleware)->pluck('name')
# Result: ["throttle", "auth", "force-json"]
```

## Quick Reference

```php
# Middleware information
Route::currentMiddleware()
app()->make(Kernel::class)->getMiddlewareGroups()
app()->make(Kernel::class)->getMiddlewareAliases()

# Authentication
Auth::check()
Auth::guard('sanctum')->check()
Auth::user()
Auth::id()

# Request inspection
$request->path()
$request->is('api/*')
$request->route()
$request->bearerToken()
$request->ip()
$request->userAgent()

# Response inspection
$response->status()
$response->headers->all()
$response->getContent()

# Logging
Log::info('Message', $context)
Log::debug('Debug info', compact('variable'))
```

## Tips

1. **Add breakpoints** at start and end of middleware
2. **Log request data** before and after middleware
3. **Check guard names** - `web` vs `api` vs `sanctum`
4. **Clear middleware cache** after changes
5. **Use terminable middleware** for post-response logging
6. **Test middleware isolation** with unit tests
7. **Check middleware order** - authentication first
8. **Use `php artisan route:list`** to see applied middleware

## Testing Middleware

```php
use Illuminate\Http\Request;

test('authentication middleware passes', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $response = $this->withToken($token)
        ->getJson('/api/v1/deals');

    $response->assertStatus(200);
});

test('authentication middleware fails', function () {
    $response = $this->getJson('/api/v1/deals');

    $response->assertStatus(401);
});

test('custom middleware logs request', function () {
    Log::fake();

    $this->getJson('/api/v1/deals');

    Log::assertLogged(function ($message) {
        return str_contains($message, 'Incoming request');
    });
});
```

## Real-world Scenarios

### Debug CORS Issues

**Symptoms:** Browser blocks API requests

**Debug:**
```php
# In HandleCors middleware
$request->headers->get('Origin')
# Result: "http://localhost:3000"

# Check CORS configuration
config('cors.paths')
config('cors.allowed_origins')
```

### Debug Rate Limiting

**Symptoms:** 429 Too Many Requests

**Debug:**
```php
# In ThrottleRequests middleware
$key = $request->fingerprint();
$attempts = RateLimiter::attempts($key);
$maxAttempts = 60;

# Check remaining
RateLimiter::remaining($key, $maxAttempts)
# Result: 0 ← Rate limit hit!

# Check reset time
RateLimiter::availableIn($key)
# Result: 45 seconds
```

### Debug CSRF

**Symptoms:** 419 CSRF token mismatch

**Debug:**
```php
# In VerifyCsrfToken middleware
$token = $request->input('_token') ?? $request->header('X-CSRF-TOKEN');
$sessionToken = $request->session()->token();

# Compare
hash_equals($sessionToken, $token)
# Result: false ← Tokens don't match

# Check if route should be excluded
$this->isReading($request)
# Result: false
```

**Fix:** Add route to `$except` array:
```php
protected $except = [
    'api/*',
    'webhook/*',
];
```
