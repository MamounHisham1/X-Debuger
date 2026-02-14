# Debugging Eloquent N+1 Query Problem

## Scenario

Page load is slow when displaying deals with their users and comments. Suspect N+1 query problem.

## Prerequisites

- Laravel application with Eloquent models
- Xdebug configured
- Query logging enabled

## Step 1: Enable Query Logging

Add to controller method or middleware:

```php
use Illuminate\Support\Facades\DB;

DB::enableQueryLog();

// Your code here

$queries = DB::getQueryLog();
dd($queries);
```

Or use Laravel Debugbar in development:
```bash
composer require --dev barryvdh/laravel-debugbar
```

## Step 2: Identify the Problem

**Controller code:**
```php
public function index()
{
    $deals = Deal::all(); // ← Potential N+1 here

    return view('deals.index', compact('deals'));
}
```

**Blade template:**
```blade
@foreach($deals as $deal)
    <tr>
        <td>{{ $deal->title }}</td>
        <td>{{ $deal->user->name }}</td>  ← N+1: Query per deal
        <td>{{ $deal->comments->count() }}</td>  ← N+1: Query per deal
    </tr>
@endforeach
```

**Query log output:**
```php
[
    ["query" => "select * from deals", "bindings" => [], "time" => 2.5],
    ["query" => "select * from users where id = ?", "bindings" => [1], "time" => 1.2],
    ["query" => "select * from comments where deal_id = ?", "bindings" => [1], "time" => 0.8],
    ["query" => "select * from users where id = ?", "bindings" => [2], "time" => 1.1],
    ["query" => "select * from comments where deal_id = ?", "bindings" => [2], "time" => 0.9],
    // ... 100+ queries for 50 deals
]
```

## Step 3: Set Breakpoints

**Breakpoint 1:** In controller, after `$deals = Deal::all()`

**Breakpoint 2:** In view, inside `@foreach` loop (use `@verbatim` for PHP)

## Step 4: Debug Current Behavior

**At breakpoint 1 (controller):**

```php
# Check if relationships are loaded
$deals->first()->relationLoaded('user')
# Result: false

$deals->first()->relationLoaded('comments')
# Result: false

# Count queries so far
count(DB::getQueryLog())
# Result: 1 (just the deals query)
```

**At breakpoint 2 (view):**

```php
# On first iteration
count(DB::getQueryLog())
# Result: 3 (deals + user + comments for first deal)

# On tenth iteration
count(DB::getQueryLog())
# Result: 21 (deals + 10 users + 10 comments)
```

## Step 5: Verify N+1 Problem

**Calculate impact:**

```php
# Number of deals
$numDeals = $deals->count();
# Result: 50

# Number of queries
$numQueries = count(DB::getQueryLog());
# Result: 101

# Expected queries with eager loading: 3
# Actual queries: 101
# Extra queries: 98 (N+1 problem)
```

**Check relationship definitions:**

```php
# Deal model
class Deal extends Model
{
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }
}
```

## Step 6: Fix with Eager Loading

**Option 1: Eager load specific relationships:**

```php
public function index()
{
    $deals = Deal::with('user', 'comments')->get();

    return view('deals.index', compact('deals'));
}
```

**Debug after fix:**

```php
# Check if relationships are preloaded
$deals->first()->relationLoaded('user')
# Result: true

$deals->first()->relationLoaded('comments')
# Result: true

# Count queries
count(DB::getQueryLog())
# Result: 3 (deals + users + comments)
```

**Option 2: Eager load nested relationships:**

```php
$deals = Deal::with('user.address', 'comments.user')->get();
```

**Option 3: Lazy eager loading (if you forget initial with):**

```php
$deals = Deal::all();
$deals->load('user', 'comments'); // Load relationships after query
```

## Step 7: Debug Eager Loading

**Verify correct queries:**

```php
DB::enableQueryLog();
$deals = Deal::with('user', 'comments')->get();
$queries = DB::getQueryLog();

# Expected queries:
# 1. select * from deals
# 2. select * from users where id in (1, 2, 3, ...)
# 3. select * from comments where deal_id in (1, 2, 3, ...)
```

**Inspect loaded relationships:**

```php
$deal = $deals->first();

# User is preloaded (no query)
$user = $deal->user;
count(DB::getQueryLog())  # Still 3 queries

# Comments are preloaded (no query)
$comments = $deal->comments;
count(DB::getQueryLog())  # Still 3 queries
```

## Step 8: Advanced Debugging

### Check Relationship Queries

```php
# Get SQL for relationship query
Deal::with('user')->toSql();
# Result: "select * from deals"

# To see relationship queries, enable query log
DB::enableQueryLog();
$deals = Deal::with('user')->get();
$queries = DB::getQueryLog();

foreach ($queries as $query) {
    echo $query['query'] . "\n";
}
```

### Lazy Loading Prevention

Throw exceptions on lazy loading (development only):

**AppServiceProvider:**
```php
if (app()->environment('local')) {
    Model::preventLazyLoading(true);
}
```

Now lazy loading throws exception:
```
Lazy loading of 'user' on Deal in view
```

### Count vs Exists

**Bad:**
```blade
@if($deal->comments->count() > 0)  ← Loads all comments
```

**Good:**
```blade
@if($deal->relationLoaded('comments'))
    @foreach($deal->comments as $comment)
        ...
    @endforeach
@else
    @if($deal->comments()->exists())  ← Only queries count
        {{ $deal->comments->count() }} comments
    @endif
@endif
```

## Common N+1 Patterns

### Pattern 1: Loop Loading

```php
# Bad - N+1
$deals = Deal::all();
foreach ($deals as $deal) {
    echo $deal->user->name;  ← Query per deal
}

# Good - Eager load
$deals = Deal::with('user')->get();
foreach ($deals as $deal) {
    echo $deal->user->name;  ← No query
}
```

### Pattern 2: Nested Loops

```php
# Bad - N+1²
$users = User::all();
foreach ($users as $user) {
    foreach ($user->deals as $deal) {
        echo $deal->comments->count();  ← Query per deal
    }
}

# Good - Eager load nested
$users = User::with('deals.comments')->get();
foreach ($users as $user) {
    foreach ($user->deals as $deal) {
        echo $deal->comments->count();  ← No query
    }
}
```

### Pattern 3: Conditional Loading

```php
# Bad - Conditional lazy loading
$deals = Deal::all();
foreach ($deals as $deal) {
    if ($deal->is_active) {
        echo $deal->user->name;  ← Query per active deal
    }
}

# Good - Always eager load
$deals = Deal::with('user')->get();
foreach ($deals as $deal) {
    if ($deal->is_active) {
        echo $deal->user->name;  ← No query
    }
}
```

## Performance Comparison

### Before Eager Loading

```php
# 50 deals, 2 relationships
# Queries: 101 (1 deals + 50 users + 50 comments)
# Time: 850ms
# Memory: 25MB
```

### After Eager Loading

```php
# 50 deals, 2 relationships
# Queries: 3 (1 deals + 1 users + 1 comments)
# Time: 85ms (10x faster)
# Memory: 15MB (40% less)
```

## Debugging Tools

### Clockwork

```bash
composer require --dev itsgoingd/clockwork
```

View queries in Clockwork browser extension.

### Telescope

```bash
composer require laravel/telescope
php artisan telescope:install
```

View queries at `/telescope/queries`.

### Custom Query Logger

```php
# AppServiceProvider
public function boot()
{
    if (app()->environment('local')) {
        DB::listen(function ($query) {
            if ($query->time > 100) {  // Log slow queries
                Log::info('Slow query', [
                    'sql' => $query->sql,
                    'bindings' => $query->bindings,
                    'time' => $query->time . 'ms'
                ]);
            }
        });
    }
}
```

## Best Practices

1. **Always eager load relationships** used in loops
2. **Use `preventLazyLoading()`** in development
3. **Query log analysis** after every feature
4. **Monitor query count** in production logs
5. **Use eager loading constraints** for large datasets:
   ```php
   Deal::with(['user' => fn($q) => $q->select('id', 'name')])
       ->get();
   ```
6. **Consider `lazy()`** for very large datasets:
   ```php
   Deal::lazy()->each(function ($deal) {
       echo $deal->title;
   });
   ```
7. **Use `lazyById()`** for chunked lazy loading:
   ```php
   Deal::lazyById(100)->each(function ($deal) {
       echo $deal->title;
   });
   ```

## Quick Reference

```php
# Eager loading
Deal::with('user')->get()
Deal::with(['user', 'comments'])->get()
Deal::with('user.address')->get()
Deal::with('user:id,name')->get()

# Lazy eager loading
$deals = Deal::all();
$deals->load('user');
$deals->load(['comments' => fn($q) => $q->latest()]);

# Relationship checking
$model->relationLoaded('user')
$model->user  → lazy loads if not loaded

# Count vs exists
$model->comments()->count()  → SELECT COUNT(*)
$model->comments()->exists() → SELECT EXISTS()
$model->comments->count()    → Loads all, then counts

# Prevent lazy loading
Model::preventLazyLoading(true);
Model::handleLazyLoadingViolationUsing(function ($model, $relation) {
    Log::warning("Lazy loading {$relation} on {$model}");
});
```
