# Pair Framework — Architecture

Read this when changing framework internals or making an architectural decision.
[AGENTS.md](AGENTS.md) owns workflow and conventions; [SKILL.md](SKILL.md) maps
components and local commands. The [v4 design](PAIR_V4_DESIGN.md) explains the
migration rationale in more detail.

## Runtime boundaries

Pair is a server-rendered MVC framework. Applications define modules under
`modules/`; the framework supplies dispatch, persistence, responses and optional
integrations. The explicit v4 path keeps these responsibilities separate:

| Layer | Responsibility | Source |
| --- | --- | --- |
| Application and router | Bootstrap, module/action resolution, access checks and dispatch | [Application](src/Core/Application.php), [Router](src/Core/Router.php) |
| Web controller | Orchestrate work, build state, return a response | [Controller](src/Web/Controller.php) |
| Request input | Immutable query/body/header access and typed accessors | [Input](src/Http/Input.php) |
| Persistence | Table mapping, casting, relations and queries | [ActiveRecord](src/Orm/ActiveRecord.php), [Query](src/Orm/Query.php) |
| Read contract | Explicit data exported to HTML state or API responses | [ReadModel](src/Data/ReadModel.php), [RecordMapper](src/Data/RecordMapper.php) |
| Output | Send a response; render page or fragment layouts with `$state` | [ResponseInterface](src/Http/ResponseInterface.php), [PageResponse](src/Web/PageResponse.php), [FragmentResponse](src/Web/FragmentResponse.php) |

Persistence objects and public read contracts serve different purposes. Map the
required data explicitly rather than exposing an entire record as an API payload.
A page state can be a plain typed object; it does not have to implement `ReadModel`.

## Internal components

Keep compatibility entry points on `Application` and `ActiveRecord`. The
components below are internal implementation details loaded through PSR-4.

| Owner | Delegated responsibility | Internal component |
| --- | --- | --- |
| `Application` | HTTPS detection and navigation versus data requests | [RequestHeaders](src/Http/RequestHeaders.php) |
| `Application` | Accept-Encoding, origin mode and CDN hints | [OutputCompression](src/Http/OutputCompression.php) |
| `Application` | Controller path and manifest class lookup for web and API modules | [ModuleControllerResolver](src/Core/ModuleControllerResolver.php) |
| `Application` | Script descriptors and HTML for scripts, stylesheets and manifests | [PageAssets](src/Html/PageAssets.php) |
| `ActiveRecord` | Conventional bindings and MySQL column descriptions | [RecordColumns](src/Orm/RecordColumns.php) |
| `ActiveRecord` | Mapped list and count filters, ordering and diagnostic text | [RecordFilters](src/Orm/RecordFilters.php) |
| `ActiveRecord` | Value conversion for hydration, assignment and writes | [RecordValues](src/Orm/RecordValues.php) |
| `ActiveRecord` | Control selection from model casts and SQL types | [RecordForm](src/Html/RecordForm.php) |

`Application` retains request state, session and authentication decisions,
controller inclusion, output buffering and notification queues. Header and
compression rules receive the current inputs on each call.

`ActiveRecord` resolves bindings on the concrete model and owns its properties,
caches and lifecycle hooks. Hydration bypasses change tracking while explicit
assignments still check generated columns and track changes. The model runs
`beforePrepareData()` and `afterPrepareData()` around write conversion, so
subclasses can still replace the outgoing row by reference.

## Web request flow

1. The application entry point loads Composer and calls `Application::getInstance()->run()`.
2. `initializeController()` selects API dispatch or the web controller flow.
   Web requests initialize the session and access checks before module execution.
3. The router selects the module and `<action>Action()` method, defaulting to `defaultAction()`.
4. The explicit controller constructor captures `Input` and calls `boot()`;
   it does not implicitly load a model or view.
5. The action performs application work and returns a `Pair\Http\ResponseInterface`.
6. The application calls `send()`. A `PageResponse` includes the module layout
   with `$state`; `renderTemplate()` wraps the captured page in the application template.
7. Other explicit responses, including fragments and JSON, own their body and
   bypass page-template wrapping. API modules and headless mode skip `renderTemplate()`.

See `Application::run()`, `initializeController()`, `runController()`, and
`renderTemplate()` for the dispatch and wrapping decisions.

`Session::extendTimeout()` updates the in-memory activity time on each call
and writes `start_time` when its DATETIME second changes. The session path
checks expiry before renewal. On `main`, [Session](src/Models/Session.php)
coordinates bulk cleanup across workers sharing `TEMP_PATH`. The
[cleanup interval](https://github.com/viames/pair/wiki/Session#bulk-cleanup)
is in seconds. The `session_time` option is in minutes.

## API request flow

[ApiController](src/Api/ApiController.php) extends the explicit web controller
with authentication helpers, [Request](src/Api/Request.php) validation and a
middleware pipeline. Custom validated request objects implement
[RequestData](src/Api/RequestData.php); response data can implement `ReadModel`.

On `main`, `initializeController()` passes the exact [configured module](https://github.com/viames/pair/wiki/Application#api-module-names)
to `handleApiRequest()`. That module supplies the controller file and optional
manifest. A missing file produces a JSON 404. The dispatcher shares its request through
`apiRequest()` during controller construction. `boot()` sets the request and
pipeline before calling `_init()`. The dispatcher checks a supplied Bearer
token before considering session authentication. An explicitly public action
without either credential skips session maintenance and still runs middleware.
See the [unreleased changes](UPGRADE_V4.md#pair-46-performance-changes-unreleased)
when comparing this flow with 4.5.1.

Use the [API reference](https://github.com/viames/pair/wiki/API) for endpoint
contracts and [patterns](PAIR_PATTERNS.md) for implementation entry points.

## Legacy MVC bridge

`Pair\Core\Controller`, `Pair\Core\Model` and `Pair\Core\View` preserve the
older implicit model/view lifecycle. Its `_init()` hook and `renderView()` path
are distinct from the explicit controller's `boot()` and returned responses.

Inspect a module's base class before choosing a pattern. A local legacy fix does
not require a module migration. Use [UPGRADE_V4.md](UPGRADE_V4.md) for migration
steps and remaining manual work.

## ORM relationships

`ActiveRecord` resolves relations from model metadata, foreign keys and mapped
classes. `getParent()` caches parent results on the record; `getRelateds()`
returns a collection. Dynamic helpers and explicit model methods can use or
customize those paths. See [persistence and relation patterns](PAIR_PATTERNS.md#persistence-and-relations)
for prerequisites, examples and query-cost considerations.

## Frontend and extension boundaries

[PairUI](assets/PairUI.js) enhances server-rendered HTML through lightweight
`data-*` directives, stores and DOM bindings. It has no mandatory build step.
Form validation and other frontend helpers live beside it under `assets/`.

Installable packages in `src/Packages` use ZIP/manifests for modules, templates,
providers or custom records. Runtime extensions use explicit bootstrap
registrations through [RuntimeExtensionInterface](src/Core/RuntimeExtensionInterface.php)
and [AdapterRegistry](src/Core/AdapterRegistry.php). These are separate mechanisms;
see the [integration reference](https://github.com/viames/pair/wiki/Integrations).

[Service contracts](src/Contracts) define shared operations for mail, storage,
text generation, embeddings, messages and hosted checkout. A runtime extension
can use `AdapterRegistry::setFactory()` to defer optional SDK initialization
until the first lookup. The registry caches successful instances. Checking a
key or listing ready instances leaves pending factories untouched.

`UploadedFile::putToStorage()` and the explicit logger transport setters accept
these contracts directly. [LogTransports](src/Services/LogTransports.php) keeps
built-in notification client construction outside the logger. Registration
alone never redirects error reports or uploads to a different provider.
