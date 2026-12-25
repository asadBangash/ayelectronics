# AI Copilot – architecture and rollout plan

## Goals
Context-aware admin assistant with read-only investigation of live data, RAG over curated knowledge, permission-aware tools, and a floating chat UI on all backend pages.

## Stack (this codebase)
- **Backend**: Laravel 10, existing `auth` + `common` + `active` middleware.
- **Frontend**: Blade layout include + vanilla JS widget (`public/js/copilot.js`).
- **LLM**: OpenAI-compatible Chat Completions via Guzzle (`OPENAI_API_KEY`).
- **Persistence**: `copilot_conversations`, `copilot_messages`.

## Components
| Layer | Location | Responsibility |
|--------|-----------|----------------|
| UI widget | `resources/views/backend/copilot/widget.blade.php` | FAB + chat panel |
| API | `App\Http\Controllers\CopilotController` | Chat, conversations |
| Agent | `App\Services\Copilot\CopilotAgent` | System prompt, tool loop |
| Tools | `App\Services\Copilot\CopilotToolRunner` | Read-only DB/knowledge |
| RAG | `App\Services\Copilot\CopilotKnowledgeService` | Markdown knowledge search |
| Context | `App\Services\Copilot\CopilotContextBuilder` | User, route, page URL |
| Security | `App\Services\Copilot\CopilotPermissionGate` | Role + Spatie permissions |
| Knowledge | `resources/copilot/knowledge/*.md` | Module workflows |

## Read-only tools (v1)
1. `search_system_knowledge` – RAG excerpts.
2. `investigate_product_stock` – requires `products-index`.
3. `get_dashboard_metrics` – requires `sales-index`, respects staff `own` scope.
4. `list_warehouses` – requires products/warehouses index.
5. `get_user_access_summary` – permission areas for current user.

## Security rules
- No raw SQL or credentials exposed to the model.
- Every tool checks permissions before querying.
- Customer portal role (`role_id` 5) blocked from Copilot.
- Tool results stored in DB for audit; user sees only final assistant text.
- **Write actions** are out of scope for v1; future tools must use explicit user confirmation.

## Enabling
1. Run `php artisan migrate`.
2. Set `OPENAI_API_KEY` (and optional `COPILOT_MODEL`) in `.env`.
3. Set `COPILOT_ENABLED=true`.

## Phase 2 (recommended)
- Expand knowledge: auto-index route names, permission labels, form field help.
- Vector RAG (pgvector / sqlite-vec) for large doc sets.
- Streaming responses (SSE) for typing UX.
- Tool: `explain_validation_error`, `lookup_sale`, `lookup_purchase`, module-aware page hints in `config/copilot.php`.
- Optional `copilot-use` permission instead of all staff roles.
- Confirmed write tools: create draft purchase, open deep links.

## Phase 3
- Proactive alerts (low stock, failed jobs).
- Multilingual replies using existing translation system.
- Module hooks (`Modules/*`) registering tools via service provider.

## Testing checklist
- Product qty zero question on `/products` triggers stock investigation when permitted.
- User without `sales-index` gets a clear denial for dashboard metrics tool.
- Missing API key shows admin notice without breaking the layout.
- Conversations are isolated per `user_id`.