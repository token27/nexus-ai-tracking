# Testing

When you develop solutions linked to `nexus-ai-tracking`, or contribute internally to the Nexus ecosystem, it is essential to isolate real storage persistence from the evaluation logic.

For these cases, the library possesses internally mocked solutions that do not touch the file system:

## InMemory Execution Store

`InMemoryExecutionStore` is the main implementation for unit testing or pure TDD. It keeps the encapsulated `ExecutionEvent` objects floating in the session, which are also inspectable via the same Builder using `runs()` or `metrics()`.

```php
use Token27\NexusAI\Tracking\Engine\TrackingEngine;

class MyModuleTest extends TestCase 
{
    public function test_it_records_content_generation()
    {
        // Clean memory tracker per test
        $tracker = TrackingEngine::using('memory');
        
        $myService = new ContentGeneratorService($tracker->getStore()); // DI testing
        $myService->execute();
        
        $runs = $tracker->query()->runs();
        
        $this->assertCount(1, $runs);
        $this->assertEquals('completed', $runs[0]->status->value);
    }
}
```

## In-Memory SQLite

If you wish to execute tests that evaluate real high-load query and simulated persistence flows, but without touching the disk or deleting the persistent state after the test:

```php
$tracker = TrackingEngine::withStore(new SqliteExecutionStore(new PDO('sqlite::memory:')));
```

The integration suites in `nexus-ai-tracking/tests/Integration` tackle these components using a crossed `DataProvider` over both stores and include this mode via direct reflection to corroborate referential validity against the real SQLite backend.

---
[❮ Previous: Backends (Stores)](backends.md) | [Next: Contributing ❯](contributing.md)
