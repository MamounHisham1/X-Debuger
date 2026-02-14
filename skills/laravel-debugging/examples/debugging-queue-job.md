# Debugging a Queue Job

## Scenario

Queue job `ProcessDealPayment` is failing silently. Jobs are dispatched but not processed.

## Prerequisites

- Xdebug installed and configured
- Queue worker running or debuggable
- Laravel queue configured

## Step 1: Identify the Job

Find the job class:
```bash
find . -name "*Payment*.php" -path "*/Jobs/*"
```

**Job:** `App\Jobs\ProcessDealPayment`

## Step 2: Inspect Job Class

Open `app/Jobs/ProcessDealPayment.php`:

```php
class ProcessDealPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 120;

    public function __construct(
        public Deal $deal
    ) {}

    public function handle(): void
    {
        // Payment processing logic
        $result = PaymentGateway::charge($this->deal);

        if (!$result->success) {
            $this->release(30); // Release back to queue for 30 seconds
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Payment failed', [
            'deal_id' => $this->deal->id,
            'error' => $exception->getMessage()
        ]);
    }
}
```

## Step 3: Set Breakpoints

Set breakpoints at:

1. **Line 25** - Start of `handle()` method
2. **Line 28** - After payment gateway call
3. **Line 33** - Inside failure check
4. **Line 40** - Inside `failed()` method

## Step 4: Configure VS Code

Create or update `.vscode/launch.json`:

```json
{
    "name": "Laravel Queue Worker",
    "type": "php",
    "request": "launch",
    "port": 9003,
    "pathMappings": {
        "${workspaceFolder}": "${workspaceFolder}"
    },
    "runtimeArgs": [
        "artisan",
        "queue:work",
        "database",
        "--once",
        "--tries=1",
        "--timeout=300"
    ]
}
```

**Note:** `--once` processes one job and exits, making debugging easier.

## Step 5: Start Debugging Session

1. In VS Code, select "Laravel Queue Worker" configuration
2. Press F5 to start debugging
3. Debug Console shows queue worker starting

## Step 6: Dispatch Test Job

```bash
php artisan tinker
>>> $deal = Deal::find(1);
>>> ProcessDealPayment::dispatch($deal);
```

Or create a test route:

```php
Route::get('/test-job', function () {
    $deal = Deal::first();
    ProcessDealPayment::dispatch($deal);
    return 'Job dispatched';
});
```

Visit `/test-job` to trigger job.

## Step 7: Inspect at Breakpoint 1

**Debug Console Commands:**

```php
# Check job instance
$this
# Result: ProcessDealPayment instance

# Inspect deal
$this->deal->toArray()
# Result: ["id" => 1, "amount" => 1000, ...]

# Check job attempts
$this->attempts()
# Result: 1

# Check max tries
$this->job->getMaxTries()
# Result: 3

# Check queue name
$this->job->getQueue()
# Result: "default"
```

**Variables Panel:**
- `$this` - Job instance
- `$this->deal` - Deal model passed to job

## Step 8: Debug Payment Gateway Call

Press **F10** (Step Over) to execute payment call.

**Inspect result:**

```php
# Check result
$result
# Result: PaymentGateway\Response instance

# Check success status
$result->success
# Result: false

# Get error message
$result->error
# Result: "Invalid API key"
```

**If exception thrown:**

```php
# In catch block, inspect exception
$exception->getMessage()
$exception->getTraceAsString()
```

## Step 9: Debug Job Release

Press **F10** to continue to line 33.

**Inspect release logic:**

```php
# Check if result failed
!$result->success
# Result: true

# See release delay
30
# Result: 30 seconds

# Check current attempt
$this->attempts()
# Result: 1
```

**Debug release:**

```php
# Before release
$this->job->isReleased()
# Result: false

$this->release(30)

# After release
$this->job->isReleased()
# Result: true
```

## Step 10: Debug Failed Job

If max attempts exceeded, `failed()` method is called.

**Breakpoint 4 (failed method):**

```php
# Inspect exception
$exception->getMessage()
# Result: "Payment gateway timeout"

# Check deal that failed
$this->deal->id
# Result: 1

# Check attempt count
$this->attempts()
# Result: 3 (max tries reached)
```

**Check failed_jobs table:**

```php
DB::table('failed_jobs')->latest()->first()
```

## Common Issues Found

### Issue 1: Job Not Processing

**Symptoms:** Job dispatched but never hits breakpoints

**Debug:**
```bash
# Check if queue worker is running
ps aux | grep "queue:work"

# Check queue connection
php artisan queue:monitor
```

**Solutions:**
- Start queue worker: `php artisan queue:work`
- Check queue connection in `.env`
- Verify queue name matches

### Issue 2: Model Not Found

**Symptoms:** `ModelNotFoundException` at breakpoint 1

**Debug:**
```php
# Check if deal still exists
Deal::find($this->deal->id)
```

**Fix:** Use soft deletes or check existence before dispatching:
```php
ProcessDealPayment::dispatchIf($deal->exists, $deal);
```

### Issue 3: Serialization Error

**Symptoms:** Job fails with serialization error

**Debug:**
```php
# Check model properties
$this->deal->getAttributes()
```

**Fix:** Implement `__serialize()` and `__unserialize()`:
```php
public function __serialize(): array
{
    return ['dealId' => $this->deal->id];
}

public function __unserialize(array $data): void
{
    $this->deal = Deal::find($data['dealId']);
}
```

### Issue 4: Memory Leak

**Symptoms:** Worker crashes after several jobs

**Debug:**
```php
# Check memory usage
memory_get_usage(true)
memory_get_peak_usage(true)
```

**Fix:**
```bash
# Restart worker after N jobs
php artisan queue:work --max-jobs=100 --memory=512
```

### Issue 5: Timeout

**Symptoms:** Job times out after 60 seconds

**Debug:**
```php
# Check job timeout
$this->job->getTimeout()
# Result: 60 (default)
```

**Fix:** Increase timeout:
```php
public $timeout = 300; // 5 minutes
```

## Queue Monitoring

### Real-time Monitoring

```bash
# Watch queue in real-time
php artisan queue:listen --verbose

# Monitor specific queue
php artisan queue:work --queue=high,default --verbose
```

### Check Queue Size

```php
use Illuminate\Support\Facades\Queue;

$size = Queue::size();
$size = Queue::size('high');
```

### Retry Failed Jobs

```bash
# Retry all failed jobs
php artisan queue:retry all

# Retry specific failed job
php artisan queue:retry {job-id}

# Check failed jobs
php artisan queue:failed
```

## Quick Reference Commands

```php
# Job properties
$this->attempts()              # Current attempt
$this->job->getMaxTries()      # Max attempts
$this->job->getTimeout()       # Timeout in seconds
$this->job->isReleased()       # Was released back to queue
$this->job->isDeleted()        # Was deleted
$this->job->hasFailed()        # Has failed

# Release strategies
$this->release(30)             # Release for 30 seconds
$this->release($this->attempts() * 60)  # Exponential backoff

# Delete job
$this->delete()                # Remove from queue

# Check queue
Queue::size()                   # Jobs in queue
Queue::push(new Job())          # Add job to queue

# Failed jobs
DB::table('failed_jobs')->count()   # Count failed jobs
DB::table('failed_jobs')->latest()->first()  # Latest failed job
```

## Tips

1. **Use `--once` flag** for debugging - processes one job and exits
2. **Set max jobs** to prevent worker running forever: `--max-jobs=1`
3. **Increase timeout** for debugging: `--timeout=600`
4. **Use specific queue** for testing: `--queue=test`
5. **Monitor worker** in real-time: `--verbose`
6. **Check logs** while debugging: `tail -f storage/logs/laravel.log`

## Testing Strategies

### Unit Test Job

```php
use App\Jobs\ProcessDealPayment;
use Illuminate\Support\Facades\Queue;

test('job processes payment', function () {
    Queue::fake();
    $deal = Deal::factory()->create();

    ProcessDealPayment::dispatch($deal);

    Queue::assertPushed(ProcessDealPayment::class, function ($job) use ($deal) {
        return $job->deal->id === $deal->id;
    });
});
```

### Integration Test with Queue

```php
use App\Jobs\ProcessDealPayment;
use Illuminate\Support\Facades\Queue;

test('job executes successfully', function () {
    $deal = Deal::factory()->create();

    // Run job synchronously
    $job = new ProcessDealPayment($deal);
    $job->handle();

    expect($deal->refresh()->status)->toBe('paid');
});
```

### Real Job Execution

```bash
# Dispatch job and wait for result
php artisan queue:work --once --verbose

# Monitor execution
php artisan queue:work --monitor --daemonize
```

## Advanced Debugging

### Job Batching

```php
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;

Bus::batch([
    new ProcessDealPayment($deal1),
    new ProcessDealPayment($deal2),
])->then(function (Batch $batch) {
    // All jobs completed successfully
})->catch(function (Batch $batch, Throwable $e) {
    // Batch failed
})->finally(function (Batch $batch) {
    // Batch finished (success or fail)
})->dispatch();
```

Set breakpoints in `then`, `catch`, `finally` callbacks.

### Job Chaining

```php
ProcessDealPayment::withChain([
    new SendPaymentConfirmation($deal),
    new UpdateDealStatus($deal),
])->dispatch();
```

Set breakpoints in each chained job.

### Job Middleware

```php
class RateLimitedJob
{
    public function middleware()
    {
        return [new RateLimited()];
    }
}
```

Set breakpoints in middleware `handle()` method.
