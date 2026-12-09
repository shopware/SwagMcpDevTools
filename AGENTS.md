# SwagMcpDevTools — Agent Guide

> **⚠️ Experimental demo.** Proof of concept and example bundle, not a supported
> product. API, tool names, parameters, and the bundle's packaging model may all
> change. Some tools work on demo data by design (the log tools read only the
> bundled `demo.log`). Do not build dependent tooling against these interfaces
> yet, and keep new tools safe to run as a demo.

## Purpose

This bundle provides developer-facing MCP diagnostic tools for Shopware. Its tools sit on top of the platform primitives in core and offer read-only introspection that a developer would run against a remote instance — staging, production, SaaS environments — that the laptop-side `ai-coding-tools` cannot reach. The log tools are the exception: they are a **demo** over a synthetic log file shipped with the bundle and never read the server's real logs (see "Log tools are demo-only" below).

## What belongs here

- Developer/operator diagnostics: background operation notifications, demo log streaming/search, (future) cache stats, (future) queue depth, (future) cron health
- Introspection of runtime state that lives on the Shopware host (filesystem, process state)
- Tools that need disk access, OPcache, or other host-level resources the core tools intentionally don't touch
- Event subscribers that write lightweight completion signals to existing Shopware entities (e.g. `notification`) for consumption by the MCP tools above
- **Scaffolding** (`src/Mcp/Prompt/Scaffold/` builders + `src/Mcp/Tool/ScaffoldTool.php`): a single `swag-dev-tools-scaffold` tool returns opinionated, Shopware-accurate instruction templates so a connected coding agent generates code (plugins, entities, endpoints, admin modules, …) with correct DI tags/ACLs/scopes. Call it with no args for the catalog, or `type` + `options` (JSON) for one artifact. The server never writes files. Backed by read-only support tools: `swag-dev-tools-list-extensions` (composer-aware target resolution) and `swag-dev-tools-list-skills`/`-load-skill` (surface core's `.agents/skills/` guidance)

## What does NOT belong here

- Merchant operator workflows (order management, product creation, analytics) — see `SwagMcpMerchantAssistant`
- Platform primitives (entity CRUD, schema, aggregations, system config) — stay in core
- Business-logic mutations or workflow side-effects. Event subscribers may write to existing notification/log entities, but must not mutate business data
- Local developer tooling (PHPStan, lint, build scripts) — lives in `shopwareLabs/ai-coding-tools`

## Tool naming

All tools use the `swag-dev-tools-` prefix:

```
swag-dev-tools-log-stream
swag-dev-tools-log-search
swag-dev-tools-notifications
swag-dev-tools-scaffold                  # single scaffolding tool (catalog + dispatch)
swag-dev-tools-list-extensions          # scaffolding support tool
swag-dev-tools-list-skills / -load-skill
                                         #   (type values: create-plugin, create-entity, extend-plugin, …)
swag-dev-tools-extend-plugin
swag-dev-tools-suggest-tooling
```

Prompts share the same `swag-dev-tools-` prefix as tools. Never use `shopware-` (reserved for core) or `merchant-` (reserved for SwagMcpMerchantAssistant).

## Portability

The bundle supports three installation layouts and the tooling resolves paths at runtime:

1. **Monorepo** — bundle at `custom/bundles/SwagMcpDevTools/`, Shopware core at `../../../src/Core`
2. **Composer-installed** — bundle at `vendor/swag/mcp-dev-tools/`, Shopware core at `vendor/shopware/core`
3. **Standalone clone** — bundle cloned standalone, Shopware core in the bundle's own `vendor/shopware/core`

Composer scripts use bare binary names (`phpstan`, `phpunit`, `php-cs-fixer`) — Composer adds `vendor/bin` to `PATH` before running scripts, so path discovery of executables is automatic across all three layouts. The `phpstan` script runs `bin/generate-phpstan-config.php` first, which uses `Composer\InstalledVersions::getInstallPath('shopware/core')` (with a monorepo fallback to `src/Core`) to render `phpstan.neon` from `phpstan.neon.dist` — PHPStan's NEON parser does not expand `%env()%` inside `includes:`, so substitution at runtime is the portable alternative.

`tests/TestBootstrap.php` uses the same `InstalledVersions` lookup (with a monorepo fallback) to locate `shopware/core/TestBootstrapper.php`.

No runtime bundle code contains hard-coded paths — only tooling does.

## Registration

Tag **tools** with `shopware.mcp.tool` and **prompts** with `shopware.mcp.prompt` in `src/Resources/config/services.xml`. `McpToolCompilerPass` in core handles DI wiring and MCP server registration automatically — no `scan_dirs` entry needed. Scaffold **builders** carry the internal `swag.dev_tools.scaffold` tag (NOT an MCP tag) and are injected into `ScaffoldTool` via a `tagged_iterator`; the support tools take `@plugin.repository`, `@app.repository`, `%kernel.project_dir%`, and `@Shopware\Core\Framework\Mcp\Context\McpContextProvider` (needed to read under the caller's `Context` — see "Coding patterns").

Feature-flag guard: each tool service carries `<tag name="shopware.feature" flag="MCP_SERVER"/>`. `FeatureFlagCompilerPass` removes tools when the flag is off, so the bundle itself does not need a `Feature::has()` check in `build()` (that would run too early, before the flag registry has been populated).

## Coding patterns

- Extend `McpToolResponse` (core) and declare `__invoke(...): McpToolResult`. Build results with `McpToolResult::success($data, $meta)` and `McpToolResult::failure($message, $code)` (`Shopware\Core\Framework\Mcp\Result`, codes from `McpToolError`). Never return a string or the legacy `{"success": …}` JSON: core deprecated the string helpers (`$this->success()`, `$this->error()`, `requirePrivilege()`, …), they throw under the 6.8 feature flag, and PHPStan rule `shopware.mcpToolLegacyStringResult` rejects a non-`McpToolResult` return type. The bundle requires shopware/core `~6.7.16`, which has `McpToolResult` but not the `…Result()` helpers (they arrive in 6.7.17), so don't call `$this->successResult()` etc. yet
- **Scaffold builders** extend `AbstractScaffoldPrompt` and return the single user-message envelope `[['role' => 'user', 'content' => $text]]` from `__invoke`; `ScaffoldTool` unwraps `[0]['content']`. Each keeps its `#[McpPrompt(name:, description:)]` on `__invoke` — `ScaffoldTool` reads it via reflection for the catalog (name → `type` minus the `swag-dev-tools-` prefix, description → summary) and reflects the params for the arg list; they are NOT registered as prompts. Use the shared helpers: `targetResolution()` (resolve-target + plugin-only guardrail), `skillFooter([...])` (authoritative core skills + core-vs-extension caveat), `toolingFooter()` (ai-coding-tools nudge). Cite real core files as "study the equivalent of `src/...`" so guidance works in monorepo and composer layouts alike. Builders must NOT duplicate rules that live in core's `.agents/skills/` — reference them and let the skill win on conflict. To add a scaffold: add a builder class + the `swag.dev_tools.scaffold` tag (no new MCP tool)
- MCP **tools** in this bundle are read-only. No `dryRun`, no write paths, no transactions inside tool invocations
- **Event subscribers** may write to existing Shopware entities (currently `notification` via `NotificationService`) to persist signals for the tools to read. Use `Context::createDefaultContext()` — `NotificationService::createNotification()` elevates to system scope internally. This applies to *subscribers only*, which run without a caller; tools must never do it (next-but-one bullet)
- For tools that need to stream progress during long-running waits, declare `RequestContext $context` as the first `__invoke` parameter — the MCP SDK injects it automatically via type hint. Call `$context->getClientGateway()->progress(float, ?float, string)` to send SSE progress notifications; it silently no-ops if the client did not send a `progressToken`
- **ACL depends on what the tool reads.** The log tools carry no privilege check because they only read the synthetic, public demo log. *DAL-backed* tools are different: they must inject `McpContextProvider`, read with the caller's `Context`, and gate on the entity's privilege. **Never call `Context::createDefaultContext()` inside a tool** — that forges a `SystemSource`, discarding the caller's identity, and any `SYSTEM_SCOPE` elevation on top of it silently bypasses both ACL and the entity's `ReadProtection`
- Privilege checks use the bundle-local `Concern\RequiresPrivileges` trait: `requirePrivilegeResult()` / `missingPrivilegesResult()` mirror core 6.7.17's helpers of the same name (`Missing privilege: …`, code `missing_privilege`). Drop the trait once the bundle requires 6.7.17
- Declare `#[McpToolRequires]` on any tool that calls `requirePrivilegeResult()`, so the Admin UI coverage warning stays accurate (`ListExtensionsTool` declares `plugin:read` + `app:read`). The demo log tools have nothing to declare and carry no attribute
- Declare the tool annotations with `annotations: new ToolAnnotations(...)` on `#[McpTool]`, following "Tool annotations" in `src/Core/Framework/Mcp/Tool/AGENTS.md` of shopware/shopware.
  Clients ask the user before every call of a tool without `readOnlyHint: true`.
  Every tool in this bundle only reads, so each sets `readOnlyHint: true, openWorldHint: false`; `ToolAnnotationsTest` pins them.
- **Protected entities go through their service, not the repository.** `notification` declares `ReadProtection(Context::SYSTEM_SCOPE)` *and* filters per caller (`adminOnly`, `requiredPrivileges`). `NotificationsTool` therefore delegates to `NotificationService::getNotifications()` — the same path `GET /api/notification/message` uses — rather than reading `notification.repository` under an elevated scope. Reading the repository directly returns every notification in the shop to any caller
- **Log tools are demo-only. Do not reintroduce real-log access.** `LogStreamTool` and `LogSearchTool` read only `LogStreamTool::DEMO_LOG_FILE` (`src/Resources/demo/demo.log`). Never add a `file`/`path` parameter, never inject `%kernel.logs_dir%`, and never read `var/log/{env}.log`. Real logs carry secrets in free-text exception messages, customer PII from payment-SDK request/response bodies, and other callers' MCP requests (the SDK logs every JSON-RPC message). Redaction cannot make that safe, and there is no ACL privilege to gate it. The README section "Security concerns: why the log tools are demo-only" has the full reasoning
- Keep `demo.log` synthetic. No e-mail addresses, credentials, tokens, real hostnames or customer data. `LogStreamToolTest::testBundledDemoLogContainsNoSensitiveData` enforces this
- The existing redaction (field-name + value-shape) stays as a backstop only. It is not a security boundary. Truncate long string values to 300 chars
- Cap response sizes. Tail-read from the end of the file, apply limits server-side before serializing

## Tests

Unit tests live in `tests/unit/`. Subdirectories mirror `src/` (`Tool/`, `Event/`, `Mcp/Prompt/…`). Do not use integration test infrastructure — unit tests only.

- **Prompt tests** — instantiate the prompt, invoke `__invoke(...)` with sample args, assert the single-user-message envelope (via the `ScaffoldPromptAssertions` trait) and that the content contains the artifact's non-negotiable reminders (e.g. admin-endpoint → `_acl`, store-api → `DecorationPatternException`, extend-plugin → "never edit vendor"). Prompts are pure — no mocks needed. Support tools that read the DAL (`ListExtensionsTool`, skill tools) mock `EntityRepository` and return an `EntitySearchResult`; skill tools also build a temp `.agents/skills/` fixture and assert graceful absence + path-traversal rejection

- **Tool tests** — mock `EntityRepository` and `RequestContext`/`ClientGateway`. For the log tools, pass a temp file path to the constructor, write fake Monolog lines, invoke the tool, assert on the returned `McpToolResult` (`->isError()`, `->data`, `->meta`, `->error->code`/`->message`), never on decoded JSON
- **Event subscriber tests** — mock `NotificationService`, construct events with mocked entities, call the handler directly, assert `createNotification` was called with expected params
- Pattern assertions for redaction go through a `#[DataProvider]` with positive + negative cases (`password` → redact; `monkey` → pass)
- The `wait=true` path can be tested without real sleeps: use `timeout=0` to force immediate timeout (loop body never executes), or mock the repository to return data on the first call so the tool returns before any `sleep()`

## Security layers

Requests to dev-tools pass through these layers (ACL applies only to the DAL-backed tools; see "Coding patterns" above):

1. **Authentication** — credentials from `.mcp.json` (`sw-access-key` + `sw-secret-access-key`)
2. **Per-integration allowlist** — tool must be enabled in Settings → Integrations → Edit MCP Tools; error: `Tool "X" is not in the allowlist for this integration. Enable it under Settings → Integrations → Edit MCP Tools.`
3. **ACL** — DAL-backed tools only. `swag-dev-tools-list-extensions` returns `Missing privilege: plugin:read` / `app:read`; `swag-dev-tools-notifications` filters per caller inside `NotificationService`; the skill tools drop extension-shipped skills rather than erroring. Allowlisting a tool is **not** a grant of the data behind it — the two layers are independent

See `src/Core/Framework/Mcp/docs/security.md` for the full layer reference and troubleshooting table.

## Core conventions

General tool patterns, response format, ACL, `McpEntityIncludes`, and registration mechanics are documented in core:

- [`src/Core/Framework/Mcp/AGENTS.md`](../../../src/Core/Framework/Mcp/AGENTS.md) — architecture overview
- [`src/Core/Framework/Mcp/Tool/AGENTS.md`](../../../src/Core/Framework/Mcp/Tool/AGENTS.md) — tool authoring rules
- [`src/Core/Framework/Mcp/docs/extensibility.md`](../../../src/Core/Framework/Mcp/docs/extensibility.md) — plugin/bundle registration walkthrough
