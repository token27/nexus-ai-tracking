# Installation

Being a core component in the ecosystem, `nexus-ai-tracking` does not have heavy dependencies beyond its standardized engine.

## Requirements

- **PHP 8.2** or higher.
- **ext-pdo_sqlite** (optional, only if you wish to use the `sqlite` backend).

## Install via Composer

(If the library is exposed or referenced in a monorepo's `composer.json`):

```bash
composer require token27/nexus-ai-tracking
```

## Quick Start and Initialization ("Zero-config")

Create your first tracker using the `TrackingEngine`, indicating the `jsonfile` driver to test data persistence.

```php
use Token27\NexusAI\Tracking\Engine\TrackingEngine;

// Use a path in your filesystem
$tracker = TrackingEngine::using('jsonfile', __DIR__ . '/storage/tracking');

echo "The chosen driver is: " . $tracker->getDriverClass();
```

*(If you need to connect it to a more robust database level, check out [Backends](backends.md))*

---
[❮ Previous: Overview](README.md) | [Next: Architecture ❯](architecture.md)
