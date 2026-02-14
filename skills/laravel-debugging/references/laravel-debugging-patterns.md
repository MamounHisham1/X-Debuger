# Laravel Debugging Patterns

## Request Lifecycle Debugging

### HTTP Request Flow

1. **Public/index.php** - Entry point
2. **Kernel::handle()** - HTTP Kernel bootstrapping
3. **Middleware** - Global and route middleware
4. **Router** - Route matching
5. **Controller** - Action method execution
6. **Response** - Response preparation and sending

### Debugging Middleware

**List all middleware:**
```php
Route::getMiddleware();
```

**Debug specific middleware:**
```bash
php artisan route:list --columns=uri,middleware
```

**Set breakpoints in middleware:**
- `app/Http/Middleware/Authenticate.php`
- `app/Http/Middleware/VerifyCsrfToken.php`
- `app/Http/Middleware/TrimStrings.php`

### Debugging Routes

**Match a route:**
```php
$route = Route::current();
$name = Route::currentRouteName();
$action = Route::currentRouteAction();
```

**List all routes:**
```bash
php artisan route:list
php artisan route:list --path=api
php artisan route:list --columns=uri,method,name
```

**Debug route parameters:**
```php
$parameters = $route->parameters;
```

## Eloquent Debugging

### Enable Query Logging

```php
use Illuminate\Support\Facades\DB;

DB::enableQueryLog();

// Run queries

$queries = DB::getQueryLog();
dd($queries);
```

### Debugging Relationships

**Check if relationship exists:**
```php
$user->relation()->exists()
```

**Get relation query:**
```php
$query = $user->posts()->toSql();
dd($query);
```

**Debug lazy vs eager loading:**
```php
// N+1 problem
$users = User::all();
foreach ($users as $user) {
    echo $user->posts->count(); // Query per user
}

// Fixed with eager loading
$users = User::with('posts')->get();
foreach ($users as $user) {
    echo $user->posts->count(); // No additional queries
}
```

### Inspect Model Attributes

```php
// Get all attributes
$attributes = $model->getAttributes();

// Get original attributes before modification
$original = $model->getOriginal();

// Get dirty attributes (changed)
$dirty = $model->getDirty();

// Check if attribute was modified
$model->isDirty('email');

// Get relationships
$relations = $model->getRelations();
```

### Debug Query Builder

```php
// Get SQL without bindings
$query = User::where('active', true)->toSql();

// Get SQL with bindings
$query = User::where('active', true)->toSql();
$bindings = User::where('active', true)->getBindings();

// Dump SQL with bindings replaced
User::where('active', true)->dd();
User::where('active', true)->ddRawSql();
```

## Queue Debugging

### Debug Queue Workers

**Check queue status:**
```bash
php artisan queue:listen
php artisan queue:work --verbose
```

**Debug specific queue:**
```bash
php artisan queue:work --queue=high,default --verbose
```

### Inspect Job Payload

```php
// In job handle()
$payload = $this->job->payload();
dd($payload);

// Get job attempts
$attempts = $this->attempts();

// Get max tries
$maxTries = $this->job->getMaxTries();
```

### Queue Job Breakpoints

Set breakpoints in:
1. Job constructor (data passed to job)
2. `handle()` method (job execution)
3. `failed()` method (if job fails)

### Common Queue Issues

**Job not processing:**
- Check queue connection: `config('queue.default')`
- Verify queue worker is running
- Check job queue name matches worker queue

**Job failing silently:**
- Check `failed_jobs` table
- Review queue logs: `storage/logs/laravel.log`
- Enable verbose mode: `--verbose`

**Memory issues:**
- Monitor memory: `memory_get_usage(true)`
- Process jobs in batches
- Restart worker after N jobs: `--max-jobs=100`

## Authentication Debugging

### Check Auth Status

```php
// Check if authenticated
Auth::check();

// Get authenticated user
$user = Auth::user();

// Check user ID
Auth::id();

// Get guard
$guard = Auth::getDefaultDriver();
```

### Debug Guards

```php
// Check all guards
$guards = array_keys(config('auth.guards'));

// Check specific guard
if (Auth::guard('api')->check()) {
    $user = Auth::guard('api')->user();
}
```

### Session Debugging

```php
// Get all session data
$all = session()->all();

// Get specific value
$value = session('key');

// Check if key exists
session()->has('key');

// Flash data for debugging
session()->flash('debug', $data);
```

## Validation Debugging

### Inspect Validation Errors

```php
// In controller after validation
$errors = $validator->errors();
$messages = $errors->messages();
$firstError = $errors->first();

// Check if specific field failed
if ($errors->has('email')) {
    $emailErrors = $errors->get('email');
}
```

### Debug Form Request

```php
// In FormRequest::authorize()
dd($this->user());

// In FormRequest::rules()
dd($this->all());

// After validation fails
protected function failedValidation(Validator $validator)
{
    dd($validator->errors()->toArray());
}
```

## Service Container Debugging

### Check Bindings

```php
// Check if binding exists
app()->bound('SomeService');

// Get binding
$service = app('SomeService');

// Check if instance is shared
app()->isShared('SomeService');

// Get all bindings
$bindings = app()->getBindings();
```

### Debug Service Providers

**List registered providers:**
```bash
php artisan package:discover
php artisan vendor:publish
```

**Check provider loading order:**
Add breakpoint in provider `register()` and `boot()` methods

## Event Debugging

### List All Events

```bash
php artisan event:list
```

### Debug Event Listeners

```php
// Get listeners for event
$listeners = Event::getListeners('SomeEvent');

// Dispatch event and capture result
$result = Event::dispatch('SomeEvent', $data);
```

### Event Breakpoints

Set breakpoints in:
- Event listener `handle()` methods
- Event subscribers

## Cache Debugging

### Inspect Cache

```php
// Check if key exists
Cache::has('key');

// Get value
$value = Cache::get('key');

// Get all cache keys (if supported)
$keys = Cache::getStore()->getKeys(); // Redis/File
```

### Cache Breakpoints

Set breakpoints in:
- Cache `remember()` callbacks
- Custom cache drivers

## Configuration Debugging

### Get Config Values

```php
// Get config value
$value = config('app.debug');

// Get all config
$all = config()->all();

// Check if config exists
config()->has('app.name');
```

### Environment Variables

```php
// Get env variable
$env = env('APP_ENV');

// Check if env exists
$hasEnv = isset($_ENV['APP_ENV']);

// Use env() with default
$debug = env('APP_DEBUG', false);
```

## Logging Debugging

### Log Levels

```php
Log::emergency($message);
Log::alert($message);
Log::critical($message);
Log::error($message);
Log::warning($message);
Log::notice($message);
Log::info($message);
Log::debug($message);
```

### Contextual Logging

```php
Log::info('User login', ['user_id' => $user->id, 'ip' => $request->ip()]);
Log::debug('Query executed', ['sql' => $query, 'bindings' => $bindings]);
```

### Watch Logs in Real-time

```bash
tail -f storage/logs/laravel.log
tail -f storage/logs/laravel.log | grep ERROR
```

## Common Debugging Scenarios

### "Route not found" Error

1. List routes: `php artisan route:list`
2. Check route definition
3. Verify HTTP method matches
4. Check route:cache: `php artisan route:clear`
5. Inspect request URL: `$request->fullUrl()`

### "401 Unauthorized" Error

1. Check authentication: `Auth::check()`
2. Verify guard: `Auth::guard('api')->check()`
3. Inspect token/session
4. Check middleware: `Authenticate.php`
5. Review user permissions

### "500 Internal Server Error"

1. Check Laravel logs: `storage/logs/laravel.log`
2. Enable debug mode: `APP_DEBUG=true`
3. Review exception stack trace
4. Check error handler: `app/Exceptions/Handler.php`
5. Verify database connection

### "Method not allowed" Error

1. Check route method vs request method
2. Verify route definition
3. Check for route:cache issues
4. Inspect form action/URL
