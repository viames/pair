# Pair Framework — Architecture

Read this when changing framework internals or making an architectural decision.
[AGENTS.md](AGENTS.md) owns workflow and conventions; [SKILL.md](SKILL.md) maps
components and local commands. The [v4 design](PAIR_V4_DESIGN.md) explains the
migration rationale in more detail.

## Runtime boundaries

Pair is a server-rendered MVC framework. Applications define modules under
`modules/`; the framework supplies dispatch, persistence, responses and optional
integrations. Pair 5 uses explicit HTTP responses to separate these responsibilities:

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
   Web requests apply their session and access policy before module execution.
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

`Session::extendTimeout()` updates activity in memory on each call and
writes `start_time` when its DATETIME second changes. The session path checks
expiry before renewal. [Session](src/Models/Session.php) coordinates bulk
cleanup across workers sharing `TEMP_PATH`. The [cleanup interval](https://github.com/viames/pair/wiki/Session#bulk-cleanup)
is in seconds. The `session_time` option is in minutes.

## Configured startup

The built-in application can start once from trusted PHP settings through
`Application::fromConfig($settings)->run()`. Supply a string `APP_ENV`, real
booleans for flags and strings for database settings. It validates the map
before startup. Explicit values take precedence over `$_ENV` and a forced
reload reuses that source. This mode skips the installer and `.env`. It
keeps the normal security headers, router, middleware and authentication.
Use server-side secrets outside the document root. Never pass request fields.
`Application::getInstance()->run()` remains the file-based entry point.

## API request flow

[ApiController](src/Api/ApiController.php) extends the explicit web controller
with authentication helpers, [Request](src/Api/Request.php) validation and a
middleware pipeline. Custom validated request objects implement
[RequestData](src/Api/RequestData.php); response data can implement `ReadModel`.

During controller construction, `Application::apiRequest()` supplies the
dispatch request to `ApiController::boot()`. An explicitly public action
without credentials skips session maintenance and still runs middleware.
Starting with alpha.4, the [API dispatcher](https://github.com/viames/pair/wiki/Application#api-module-names)
uses the exact configured module to resolve its controller file and optional
manifest. A missing file produces a JSON 404. The default module is `api`.

For mobile Bearer requests, `Application` skips web session housekeeping.
`ApiToken::resolveBearer()` checks the access digest, expiration and revocation
and joins the built-in user in one read. A missing, disabled or locked owner
triggers revocation and denial. User subclasses retain their own loading path.

On a fresh MySQL connection the built-in lookup can send session charset
setup and the bound SELECT in one client round trip. Both SQL statements
still execute. Pair preserves the PDO driver settings. Existing connections,
traced queries and drivers without emulated prepares use the ordinary read.
When a new connection requires separate statements, Pair initializes the
same private handle before publishing it. Ordinary requests still get
fresh sessions. Only an explicit `connectPersistent()` requests persistence.

On GET requests outside `auth` and `signup`, the built-in application and
user read only the owner's ID, eligibility, locale, group and superuser flag
alongside the token identity. `requireAuth()->id` uses that same snapshot.
Reading another user field triggers one extra join, guarded by token ID,
owner, digest, expiry, revocation and the original account policy. A mismatch
returns HTTP 401. Account routes, writes and custom hooks retain eager loading.

A controller can declare `public const array BEARER_PROFILE_ACTIONS = ['orders'];`
to capture the public profile with the original identity check on specific
built-in GET actions. The protected `$this->bearerProfile` array contains
only `id`, `username`, `email`, `name` and `surname`. It describes the account
at authentication time. Use `requireAuth()` for identity and access policy.
Registration of application middleware disables the snapshot. If it is null,
the usual `User` access path is available. The snapshot never initializes
ORM fields. A later `User` profile read still checks the live token and policy.

Authorization runs on each request. Token metadata loads only when accessed,
with a second check of the token ID, owner, digest, expiration and revocation.
A concurrent rotation therefore cannot expose the replacement token.
For built-in Bearer logout and rejected accounts, a weak reference associates
each lazy token with its verified ID, owner and digest. A conditional update
checks those values, expiry and revocation without a metadata read.
A Bearer credential takes precedence over a supplied web session ID. The
built-in user locale is bound immediately and resolved on translator use.

Use the [API reference](https://github.com/viames/pair/wiki/API) for endpoint
contracts and [patterns](PAIR_PATTERNS.md) for implementation entry points.

## Pair 5 controller migration

The implicit controller and view bridge was removed. Use explicit actions
with returned responses. `Pair\Core\Model` remains available. Follow the
[Pair 5 migration guide](UPGRADE_V5.md) before upgrading an application.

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
