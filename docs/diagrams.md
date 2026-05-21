# Architecture & Flow Diagrams

Visual reference for the `nexus-ai-tracking` ecosystem architecture, data flows, and extension points.

---

## 1. Component Architecture

High-level overview of all components and their relationships.

```mermaid
graph TD
    subgraph Engine["Entry Layer"]
        TE["TrackingEngine<br/>(static facade)"]
    end

    subgraph Builder["Builder Layer"]
        TB["TrackingBuilder<br/>(fluent session)"]
        EB["EventBuilder<br/>(record events)"]
        QB["QueryBuilder<br/>(query store)"]
    end

    subgraph Core["Core Models"]
        EE["ExecutionEvent<br/>(immutable VO)"]
        ED["EventData<br/>(payload builder)"]
        EF["EventFilter<br/>(query criteria VO)"]
        QM["QueryMetrics<br/>(metrics VO)"]
        RS["RunSummary<br/>(run projection)"]
        DB["DynamicBag<br/>(payload OO wrapper)"]
    end

    subgraph Registry["Registry Layer"]
        TR["TrackingRegistry<br/>(driver resolver)"]
        DSC["DefaultStoreCatalog<br/>(built-in drivers)"]
        SPI["StoreProviderInterface<br/>(extension point)"]
    end

    subgraph Stores["Storage Layer"]
        IS["InMemoryExecutionStore"]
        JS["JsonFileExecutionStore"]
        SS["SqliteExecutionStore"]
        NS["NullExecutionStore"]
        CS["CustomStore<br/>(user-provided)"]
    end

    subgraph Contracts["Contracts"]
        ESI["ExecutionStoreInterface"]
    end

    TE -->|"::using() / ::null() / ::withStore() / ::withProvider()"| TB
    TE --> TR
    TR --> DSC
    TR --> SPI

    TB -->|"->track()"| EB
    TB -->|"->query()"| QB

    EB -->|"->withData()"| ED
    EB -->|"->record()"| ESI
    EB -->|"->build()"| EE

    QB -->|"->metrics()"| EF
    QB -->|terminal| QM
    QB -->|terminal| RS

    AF --> ESI
    ESI --> IS
    ESI --> JS
    ESI --> SS
    ESI --> NS
    ESI --> CS

    DSC -.->|"registers"| IS
    DSC -.->|"registers"| JS
    DSC -.->|"registers"| SS
    DSC -.->|"registers"| NS

    style Engine fill:#4f46e5,color:#fff
    style Builder fill:#0891b2,color:#fff
    style Registry fill:#059669,color:#fff
    style Stores fill:#d97706,color:#fff
    style Core fill:#7c3aed,color:#fff
    style Contracts fill:#dc2626,color:#fff
```

---

## 2. Event Recording Flow

Sequence of calls when recording an execution event via the fluent API.

```mermaid
sequenceDiagram
    participant User
    participant TE as TrackingEngine
    participant TB as TrackingBuilder
    participant EB as EventBuilder
    participant ED as EventData
    participant Store as ExecutionStore

    User->>TE: ::using('sqlite', $path)
    TE->>TB: new TrackingBuilder(SqliteExecutionStore)
    TE-->>User: TrackingBuilder

    User->>TB: ->track(STEP_COMPLETED, 'run-001')
    TB->>EB: new EventBuilder(type, runId, store, parent=TB)
    TB-->>User: EventBuilder

    User->>EB: ->withModel('gpt-4o')
    User->>EB: ->withCostUsd(0.05)
    User->>EB: ->withTokens(1250)
    User->>EB: ->withLatencyMs(1500)

    Note over User,EB: Optionally use EventData VO:<br/>->withEventData(EventData::create()->...)

    User->>EB: ->record()
    EB->>EB: build ExecutionEvent (auto ID + timestamp)
    EB->>Store: record(ExecutionEvent)
    Store-->>EB: void
    EB-->>User: TrackingBuilder (parent, for chaining)
```

---

## 3. Query Flow

Sequence of calls when querying the store via `QueryBuilder`.

```mermaid
sequenceDiagram
    participant User
    participant TE as TrackingEngine
    participant TB as TrackingBuilder
    participant QB as QueryBuilder
    participant EF as EventFilter
    participant Store as ExecutionStore

    User->>TE: ::using('sqlite', $path)
    TE-->>User: TrackingBuilder

    User->>TB: ->query()
    TB->>QB: new QueryBuilder(store)
    TB-->>User: QueryBuilder

    User->>QB: ->withData('model', 'gpt-4o')
    User->>QB: ->withData('content_type', 'article')
    User->>QB: ->withLastPeriod('-7 days')

    alt terminal: metrics
        User->>QB: ->metrics()
        QB->>EF: filter.build()
        QB->>Store: metrics(EventFilter)
        Store-->>User: QueryMetrics
    else terminal: runs
        User->>QB: ->runs(10)
        QB->>Store: runs(filter, 10, 0)
        Store-->>User: RunSummary[]
    else terminal: search
        User->>QB: ->search(50)
        QB->>Store: findEvents(filter, 50, 0)
        Store-->>User: ExecutionEvent[]
    end
```

---

## 4. Extension Flow (Custom Backend)

How a developer plugs in a custom store (e.g. MySQL, Redis, BigQuery).

```mermaid
flowchart LR
    subgraph YourCode["Your Code / Package"]
        CS["MyMySqlStore\nimplements ExecutionStoreInterface"]
        CP["MyMySqlProvider\nimplements StoreProviderInterface"]
    end

    subgraph Library["nexus-ai-tracking"]
        TE["TrackingEngine"]
        TR["TrackingRegistry"]
        TB["TrackingBuilder"]
    end

    subgraph Storage["Storage"]
        DB[("MySQL DB")]
    end

    CP -->|"create(driver, path)"| CS
    CS --> DB

    TE -->|"::withProvider(MyMySqlProvider)"| TR
    TR -->|"resolve('mysql', $dsn)"| CP
    TR -->|"returns"| CS
    TE -->|"->make('mysql', $dsn)"| TB

    style YourCode fill:#f0fdf4,stroke:#16a34a
    style Library fill:#eff6ff,stroke:#2563eb
    style Storage fill:#fefce8,stroke:#ca8a04
```

---

## 5. Dependency Graph (nexus-ai ecosystem)

```mermaid
graph BT
    tracking["nexus-ai-tracking"]
    content["nexus-ai-content"]
    pricing["nexus-ai-pricing"]
    tokenizer["nexus-ai-tokenizer"]
    articles["nexus-ai-articles"]

    content -->|"uses"| tracking
    content -->|"uses"| pricing
    content -->|"uses"| tokenizer
    articles -->|"uses"| content

    style tracking fill:#4f46e5,color:#fff
    style content fill:#0891b2,color:#fff
    style pricing fill:#059669,color:#fff
    style tokenizer fill:#7c3aed,color:#fff
    style articles fill:#dc2626,color:#fff
```

---
[❮ Previous: Architecture](architecture.md) | [Next: Fluent API Reference ❯](fluent-api.md)
