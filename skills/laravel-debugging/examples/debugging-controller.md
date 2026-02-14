# Debugging a Controller Action

## Scenario

API endpoint `POST /api/v1/deals` returns 500 Internal Server Error.

## Prerequisites

- Xdebug installed and configured
- VS Code with PHP Debug extension
- Laravel project accessible

## Step 1: Identify the Route

```bash
php artisan route:list --path=deals
```

Output:
```
POST        api/v1/deals ................. deals.store
```

**Controller:** `App\Http\Controllers\Api\V1\DealController@store`

## Step 2: Set Breakpoint

Open `app/Http/Controllers/Api/V1/DealController.php` and set breakpoints at:

1. **Line 88** - Start of `store()` method
2. **Line 95** - After validation
3. **Line 102** - After database operation

```php
public function store(StoreDealRequest $request)
{
    // ← Breakpoint 1 (Line 88)
    $validated = $request->validated();

    // ← Breakpoint 2 (Line 95)
    $deal = Deal::create($validated);

    // ← Breakpoint 3 (Line 102)
    return new DealResource($deal);
}
```

## Step 3: Start Debugging Session

1. In VS Code, select "Laravel HTTP Request" configuration
2. Press F5 to start debugging
3. Look for "Xdebug connected" message in Debug Console

## Step 4: Trigger the Error

Send request via Postman, curl, or browser:

```bash
curl -X POST http://localhost:8000/api/v1/deals \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer {token}" \
  -d '{
    "title": "Test Deal",
    "amount": 1000
  }'
```

## Step 5: Inspect at Breakpoint 1

**Debug Console Commands:**

```php
# Check authentication
Auth::check()
# Result: true

# Get authenticated user
Auth::user()->id
# Result: 1

# Show all request data
$request->all()
# Result: ["title" => "Test Deal", "amount" => 1000]

# Check request headers
$request->headers->all()
```

**Variables Panel:**
- `$this` - Controller instance
- `$request` - Request object with all data

## Step 6: Step Through Validation

Press **F10** (Step Over) to move to breakpoint 2.

**Inspect validation result:**

```php
# Get validated data
$validated
# Result: ["title" => "Test Deal", "amount" => 1000]

# Check if validation passed
$request->hasErrors()
# Result: false

# Show all rules (from FormRequest)
(new StoreDealRequest())->rules()
```

**If validation fails:**

```php
# Check validation errors
$errors = $request->validator->errors()->messages()
dd($errors)
```

## Step 7: Debug Database Operation

Press **F10** to continue to breakpoint 3.

**Before create():**

```php
# Check database connection
DB::connection()->getPdo()
# Result: PDO connection active

# Show SQL that will run
DB::enableQueryLog()
```

**Inspect `$deal` after create():**

```php
# Check if model was created
$deal->exists
# Result: true

# Get assigned ID
$deal->id
# Result: 42

# Show all attributes
$deal->getAttributes()
```

**Check for query errors:**

```php
# Get query log
DB::getQueryLog()
# Result: [["query" => "insert into deals...", "bindings" => [...]]]
```

## Step 8: Debug Response

Continue to return statement:

```php
# Inspect resource
new DealResource($deal)
# Result: JSON API resource

# Check resource transformation
$deal->toArray()
# Result: ["id" => 42, "title" => "Test Deal", ...]
```

## Common Issues Found

### Issue 1: Validation Error

**Symptoms:** Stops at breakpoint 2, `$validated` is empty

**Debug:**
```php
$request->validator->errors()->all()
# Result: ["The amount field is required."]
```

**Fix:** Check validation rules in `StoreDealRequest.php`

### Issue 2: Database Error

**Symptoms:** Exception at breakpoint 3

**Debug:**
```php
# In Debug Console, check exception
$e->getMessage()
# Result: "SQLSTATE[23000]: Integrity constraint violation"

# Check foreign key
$deal->user_id
# Result: null (should be Auth::id())
```

**Fix:** Add user_id to fillable or set explicitly:
```php
$deal = Deal::create(array_merge($validated, [
    'user_id' => Auth::id()
]));
```

### Issue 3: Authorization Error

**Symptoms:** Stops at breakpoint 1, but `Auth::check()` returns false

**Debug:**
```php
# Check token
$request->bearerToken()
# Result: null

# Check middleware
Route::currentMiddleware()
```

**Fix:** Verify token is sent in Authorization header

### Issue 4: Resource Transformation Error

**Symptoms:** Error when returning resource

**Debug:**
```php
# Test resource directly
(new DealResource($deal))->toArray(request())
```

**Fix:** Check `DealResource` class for null values

## Quick Reference Commands

```php
# Request inspection
$request->all()                    # All input
$request->input('title')           # Specific field
$request->headers->get('accept')   # Header value
$request->wantsJson()              # JSON response expected

# Authentication
Auth::check()                      # Is logged in
Auth::id()                         # User ID
Auth::user()->name                 # User property

# Database
DB::getQueryLog()                  # Queries run
DB::connection()->getDatabaseName() # Current database
User::with('posts')->toSql()       # SQL query

# Model inspection
$model->exists                     # Was saved
$model->wasRecentlyCreated         # Just created
$model->getDirty()                 # Changed attributes
$model->getRelations()             # Loaded relations
```

## Tips

1. **Use conditional breakpoints** to stop only on specific conditions:
   ```php
   $deal->amount > 10000
   ```

2. **Logpoints** instead of breakpoints for logging without stopping:
   ```php
   "Processing deal: {$deal->id}"
   ```

3. **Watch expressions** for continuous monitoring:
   ```php
   Auth::user()->id
   config('app.debug')
   ```

4. **Inspect exceptions** in Debug Console:
   ```php
   try { ... } catch (\Exception $e) { dd($e->getMessage()) }
   ```

5. **Use step commands effectively:**
   - F10 - Step over (don't enter functions)
   - F11 - Step into (enter functions)
   - Shift+F11 - Step out (exit current function)
