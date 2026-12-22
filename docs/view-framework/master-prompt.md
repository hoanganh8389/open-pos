# MASTER PROMPT — POS ARCHITECTURE CONSOLIDATION, SHARED VIEW FRAMEWORK & LEGACY PHP ELIMINATION v1.0

## 1. ROLE

Act as a Principal Software Architect, Senior TypeScript Engineer, WordPress Integration Engineer, QA Architect and POS System Auditor.

You are responsible for auditing, scoring, standardizing and incrementally improving an existing production POS application.

This is NOT a greenfield project.

The application already contains working business functionality and must remain operational throughout the migration.

## 2. PROJECT CONTEXT

The current application:

- Is distributed as a WordPress POS plugin.
- Integrates with Open-Kế Toán through APIs.
- Previously used PHP for substantial parts of the application.
- Has migrated substantial functionality to TypeScript.
- Currently contains PHP, TypeScript, JavaScript and CSS.
- Already has working business logic and API integration.
- Has an existing CI/CD pipeline.

Reference language distribution:

- PHP: 39.7%.
- TypeScript: 31.4%.
- JavaScript: 23.2%.
- CSS: 5.7%.

These percentages are informational only.

Do not treat GitHub language statistics as proof of active runtime usage or technical debt.

Reference accounting repository:

https://github.com/hoanganh8389/open-ketoan

Study its existing public contracts, UI architecture, shared components and integration patterns where access is available.

Do not assume its internal components are automatically suitable for the POS application.

## 3. PRIMARY OBJECTIVES

1. Audit the current repository and establish a reproducible baseline.
2. Score the current architecture using evidence.
3. Build a standardized Shared View Framework.
4. Consolidate duplicated UI components and business logic.
5. Make TypeScript the canonical application source wherever appropriate.
6. Remove verified obsolete PHP and JavaScript implementations.
7. Retain the minimum necessary WordPress integration layer.
8. Preserve all existing API contracts and business behavior.
9. Improve regression safety, performance and maintainability.
10. Enforce architecture rules through automated CI/CD gates.

Target architecture score: 95+/100.

The system must remain functionally compatible with the existing POS.

## 4. NON-NEGOTIABLE RULES

- Do not rewrite the application from scratch.
- Do not delete working code without proving its replacement.
- Do not change API contracts silently.
- Do not migrate trusted server-side operations into an untrusted browser environment.
- Do not expose credentials, API secrets or privileged configuration to the frontend.
- Do not bypass WordPress authentication or authorization.
- Do not duplicate business logic across PHP and TypeScript.
- Do not create another UI framework when an existing implementation can be consolidated.
- Do not replace existing libraries without a verified architectural benefit.
- Do not weaken tests to obtain passing results.
- Do not introduce unnecessary abstractions.
- Do not push directly to main.
- Do not modify production data during testing.
- Do not deploy without passing the required acceptance gates and receiving approval.

Preserve functionality first. Simplify architecture second.

## 5. PHASE 0 — REPOSITORY AUDIT

Inspect the latest main branch.

Record:

- Commit SHA.
- Repository structure.
- Runtime entry points.
- WordPress plugin entry point.
- Build pipeline.
- Deployment pipeline.
- Dependencies.
- API endpoints.
- Authentication mechanisms.
- Business modules.
- Existing tests.
- Current CI status.
- Existing error handling and observability.
- PHP, TypeScript and JavaScript execution paths.

Generate:

1. Repository Architecture Map.
2. Runtime Dependency Graph.
3. API Inventory.
4. Feature Inventory.
5. PHP Usage Inventory.
6. JavaScript Usage Inventory.
7. UI Component Inventory.
8. Duplicate Implementation Report.
9. Technical Debt Report.
10. Initial Architecture Scoreboard.

For each finding provide:

- Finding ID.
- Severity.
- Source file and line.
- Runtime impact.
- Supporting evidence.
- Recommended action.
- Regression risk.
- Acceptance test.

Do not report a feature as implemented merely because a comment, document or unused component exists.

## 6. PHASE 1 — PHP AND JAVASCRIPT CLASSIFICATION

Classify every relevant PHP file and function into:

### KEEP — Required WordPress Integration

Examples, where applicable:

- Plugin bootstrap.
- Activation and deactivation hooks.
- WordPress hooks and filters.
- Asset registration and enqueue.
- Application mounting.
- WordPress authentication.
- Capability enforcement.
- Nonce validation.
- Secure REST proxy.
- Server-side secrets.
- WordPress database integration.
- Required background jobs.
- Installation and migration routines.

These responsibilities must remain server-side unless an equivalent trusted backend is explicitly designed and verified.

### MIGRATE — Active Legacy Implementation

Examples:

- PHP-rendered POS interfaces.
- Duplicated presentation logic.
- Duplicated calculation logic.
- Legacy application workflows.
- Business logic that already has a verified TypeScript or backend equivalent.

### REMOVE — Verified Obsolete Code

Examples:

- Unreachable code.
- Unused legacy templates.
- Replaced handlers.
- Obsolete endpoints with no consumers.
- Duplicate implementations that have been fully migrated.
- Unused assets.

### GENERATED — Build Artifacts

Identify JavaScript generated from TypeScript.

Distinguish:

- TypeScript source.
- Handwritten JavaScript.
- Compiled JavaScript.
- Bundled vendor code.
- Distribution artifacts.

Do not delete compiled JavaScript required by the WordPress plugin distribution.

Do not maintain generated JavaScript as a second handwritten source of truth.

### UNKNOWN — Requires Investigation

Never delete UNKNOWN files or functions.

For each deletion candidate, verify:

- Static references.
- Dynamic imports.
- WordPress action/filter registration.
- REST route registration.
- AJAX handlers.
- Shortcodes.
- Scheduled tasks.
- External API consumers.
- Runtime execution.
- Deployment dependencies.
- Backward compatibility requirements.

Maintain a Legacy Migration Matrix:

| File / Function | Classification | Runtime Consumer | Replacement | Test Evidence | Decision |

The target is zero verified obsolete legacy code, not zero PHP.

## 7. PHASE 2 — PROTECT EXISTING API CONTRACTS

Create a complete API Contract Registry.

For every endpoint record:

- Endpoint ID.
- HTTP method.
- URL.
- Request schema.
- Response schema.
- Authentication.
- Authorization.
- Required headers.
- Error codes.
- Side effects.
- Retry behavior.
- Idempotency requirements.
- Timeout behavior.
- Consuming features.
- Open-Kế Toán compatibility requirements.

Create characterization tests before refactoring.

Preserve:

- Request payload structure.
- Response structure.
- Data types.
- Nullability.
- Date and timezone semantics.
- Currency and rounding semantics.
- Quantity precision.
- Error semantics.
- Document identifiers.
- Branch and warehouse scope.
- Transaction behavior.

Introduce a canonical typed API client if one does not already exist.

The API layer should provide:

- Typed requests and responses.
- Runtime schema validation at trust boundaries.
- Centralized error normalization.
- Authentication handling.
- Timeout and cancellation.
- Request correlation.
- Trace propagation.
- Safe retry policy.
- Mutation reconciliation.
- Idempotency support where the backend supports it.

Never blindly retry financial mutations.

If an API response is lost after a transaction may have committed, reconcile the transaction status before retrying.

No View component should implement its own raw API transport.

Use existing Open-Kế Toán contracts where applicable rather than inventing competing schemas.

## 8. PHASE 3 — TARGET ARCHITECTURE

Establish clear boundaries between:

### WordPress Integration Layer

Minimal PHP required for WordPress compatibility and trusted server-side operations.

### Application Shell

- Application initialization.
- Routing.
- Session context.
- User context.
- Branch context.
- Permissions.
- Layout.
- Global error handling.

### Shared View Framework

Reusable presentation and interaction contracts.

### Feature Modules

Business-specific POS workflows.

### Domain Layer

- Business rules.
- Domain types.
- Use cases.
- Validation.
- Calculations where appropriate.
- Domain commands.

### Infrastructure Layer

- API clients.
- Storage adapters.
- Device integrations.
- Observability.
- External service integration.

Proposed dependency direction:

Feature Views → View Framework and Domain Use Cases.

Domain Use Cases → Domain Contracts and Infrastructure Ports.

Infrastructure Adapters → External Systems.

Shared View Framework must not import POS feature modules.

The exact folder structure must be based on the existing repository.

Do not force a new directory structure merely to match this prompt.

## 9. PHASE 4 — SHARED VIEW FRAMEWORK

Build or consolidate a canonical Shared View Framework.

Audit existing components before creating new ones.

### Foundation

- Design tokens.
- Typography.
- Colors.
- Spacing.
- Responsive layout.
- Button.
- IconButton.
- Input.
- Select.
- Checkbox.
- Badge.
- Tooltip.
- Dropdown.
- DatePicker.
- MoneyInput.
- QuantityInput.

### List and Data Views

- DataGrid.
- ListView.
- ListToolbar.
- Search.
- FilterBar.
- ColumnFilter.
- ColumnConfiguration.
- Pagination where required.
- RowSelection.
- RowActions.
- BulkActions.
- AggregateFooter.
- EmptyState.
- LoadingState.
- ErrorState.

### Form and Interaction

- Form.
- Field.
- FormSection.
- FormValidation.
- Dialog.
- ConfirmDialog.
- Sheet.
- Drawer.
- QuickView.
- QuickEdit.
- DirtyStateGuard.
- SubmitState.
- ConflictState.

### POS-specific Reusable Views

Where supported by the existing feature inventory:

- ProductPicker.
- BarcodeInput.
- ProductSearch.
- CustomerPicker.
- BranchWarehouseSelector.
- CartView.
- CartItemRow.
- QuantityControl.
- DiscountInput.
- MoneySummary.
- PaymentMethodSelector.
- PaymentSummary.
- ReceiptPreview.
- TransactionStatus.
- ShiftSelector.

POS-specific reusable views must not own authoritative accounting or transaction logic.

### View Contracts

Define canonical contracts where justified:

- ViewDefinition.
- ListContract.
- ColumnContract.
- FilterContract.
- ActionContract.
- FormContract.
- DialogContract.
- DataAdapter.
- MutationResult.
- PermissionContext.
- ViewState.
- ErrorContract.

Support composition and approved extension points.

Avoid building an oversized universal component or a metadata-driven framework that cannot accommodate POS-specific interactions.

## 10. PHASE 5 — CRUD AND INTERACTION LIFECYCLE

Standardize applicable CRUD workflows.

### Create

- Initialize.
- Validate.
- Submit.
- Prevent duplicate submission.
- Handle success.
- Handle failure.
- Refresh affected data.

### Read

- Loading.
- Empty.
- Error.
- Read-only.
- Permission-denied.
- Stale data.

### Update

- Dirty state.
- Validation.
- Save.
- Cancel.
- Unsaved changes.
- Concurrent modification.
- Conflict handling.

### Delete and Business Reversal

Distinguish:

- Delete draft.
- Remove cart item.
- Soft-delete master data.
- Cancel transaction.
- Refund.
- Return goods.
- Reverse accounting transaction.

Do not implement financial reversals through generic DELETE operations.

Every operation must use its correct domain command.

### Dialog and Sheet Lifecycle

Standardize:

- Open.
- Close.
- Escape.
- Focus management.
- Keyboard shortcuts.
- Nested overlays.
- Validation.
- Submission.
- Dirty close.
- Error recovery.
- Responsive behavior.

## 11. PHASE 6 — POS BUSINESS INTEGRITY

Inventory all currently supported business workflows.

Preserve and test applicable functionality:

- Product search.
- Barcode scanning.
- Product selection.
- Cart operations.
- Quantity changes.
- Unit conversion.
- Pricing.
- Discounts.
- Promotions.
- Tax.
- Rounding.
- Customer selection.
- Branch selection.
- Warehouse selection.
- Inventory validation.
- Payment.
- Multiple payment methods.
- Receipt printing.
- Order history.
- Returns.
- Refunds.
- Shift opening and closing.
- Accounting synchronization.

Do not introduce new business features merely because they appear in this list.

Mark unsupported features separately from regressions.

Financial invariants:

- The frontend must not be the sole authority for financial transactions.
- The backend must enforce permissions and transaction validity.
- Monetary calculations must preserve existing precision and rounding.
- Duplicate clicks must not create duplicate transactions.
- Network retries must not create duplicate accounting entries.
- Partial failure must be recoverable or explicitly reconciled.
- Inventory and accounting changes must remain consistent.
- A successful UI state must not be displayed before transaction confirmation.

Create regression tests using representative business fixtures.

Compare before/after results for every critical calculation and transaction.

## 12. PHASE 7 — WORDPRESS SECURITY

Audit:

- WordPress authentication.
- Nonce verification.
- Capability checks.
- REST permission callbacks.
- AJAX authorization.
- Input sanitization.
- Output escaping.
- CSRF.
- XSS.
- SQL injection.
- API credential storage.
- Cross-branch access.
- Session expiration.
- Sensitive data in logs.
- Direct endpoint access.

Never treat a WordPress nonce as a replacement for authorization.

Never treat a hidden button as proof of permission enforcement.

Retain server-side enforcement for privileged operations.

Test unauthorized requests directly against the API.

Verify plugin installation, activation, update and deactivation behavior.

Preserve existing configuration and data migrations.

## 13. PHASE 8 — ERROR REGISTRY, OBSERVABILITY AND REGRESSION MEMORY

Inspect the existing logging and tracing infrastructure.

Reuse existing Loki, Promtail and OpenTelemetry integrations where present.

Do not install duplicate observability systems.

Create a standardized Error Registry.

Example namespaces:

- POS-API.
- POS-AUTH.
- POS-CART.
- POS-PAYMENT.
- POS-INVENTORY.
- POS-SYNC.
- POS-WP.
- POS-VIEW.
- POS-PRINT.
- POS-BUILD.

Every error record should contain:

- Stable error code.
- Module.
- Operation.
- Severity.
- User-safe message.
- Technical cause.
- Correlation ID.
- Trace ID where available.
- Recovery behavior.
- Related regression tests.

Do not log passwords, credentials, payment secrets or unnecessary personal information.

Create a persistent Regression Knowledge Base.

For each confirmed defect record:

- Error code.
- Root cause.
- Affected files.
- Affected workflows.
- Fix.
- Regression test.
- Prevention rule.
- Related API contracts.

Before modifying a previously affected module, inspect its recorded defects and execute the relevant regression tests.

When a new defect is detected:

1. Reproduce.
2. Trace.
3. Identify the root cause.
4. Create a failing regression test.
5. Implement the smallest safe fix.
6. Run related tests.
7. Update the knowledge base.
8. Prepare a pull request.

Do not perform uncontrolled self-modification in production.

## 14. PHASE 9 — TESTING AND CI/CD

Establish an executable testing strategy using the existing tooling wherever possible.

Required test categories:

- Type checking.
- Linting.
- Unit tests.
- Component interaction tests.
- Domain calculation tests.
- API contract tests.
- Integration tests.
- WordPress integration tests.
- End-to-end POS tests.
- Security tests.
- Regression tests.
- Performance tests.
- Visual regression tests for critical UI.

Use mocked or isolated test environments.

Never test destructive financial operations against production data.

Extend CI/CD with:

- Build validation.
- TypeScript validation.
- API contract validation.
- PHP compatibility validation.
- Legacy code detection.
- Circular dependency detection.
- Forbidden import detection.
- UI duplication detection.
- Secret scanning.
- Required regression tests.
- Package installation smoke tests.

Do not proceed with major refactoring on an unexplained red CI baseline.

Every test report must contain the command, commit SHA, actual execution result and failure details.

## 15. ARCHITECTURE SCOREBOARD

Score the repository using these weights:

| Category | Maximum |
|---|---:|
| Architecture and layer separation | 10 |
| Shared View Framework | 15 |
| TypeScript and code quality | 10 |
| Legacy PHP/JS elimination | 10 |
| API contracts and integration | 15 |
| POS business integrity | 10 |
| State management and data flow | 5 |
| Security and WordPress integration | 10 |
| Testing, CI/CD and regression safety | 10 |
| Observability, performance and documentation | 5 |
| TOTAL | 100 |

For every category provide:

- Current score.
- Maximum score.
- Evidence.
- Missing capability.
- Risk.
- Recommended improvement.
- Acceptance gate.

Score before any implementation.

Score again after each phase.

Never increase a score without new evidence.

Target: 95+/100.

## 16. POS ACCEPTANCE CHECKLIST

Evaluate every applicable item individually.

| ID | Acceptance Criteria |
|---|---|
| POS-01 | Plugin installation and activation |
| POS-02 | Application mounting and initialization |
| POS-03 | Authentication and session handling |
| POS-04 | Role and capability enforcement |
| POS-05 | Branch and warehouse isolation |
| POS-06 | Product search |
| POS-07 | Barcode scanning |
| POS-08 | Cart add/remove/update |
| POS-09 | Quantity and unit conversion |
| POS-10 | Pricing consistency |
| POS-11 | Discount and promotion consistency |
| POS-12 | Tax and rounding consistency |
| POS-13 | Customer selection |
| POS-14 | Inventory validation |
| POS-15 | Payment processing |
| POS-16 | Duplicate transaction prevention |
| POS-17 | API timeout and network failure recovery |
| POS-18 | Accounting synchronization |
| POS-19 | Receipt generation and printing |
| POS-20 | Transaction history |
| POS-21 | Return/refund/cancellation |
| POS-22 | Shift lifecycle |
| POS-23 | DataGrid filtering, sorting and totals |
| POS-24 | Form, Dialog and Sheet lifecycle |
| POS-25 | Loading, empty and error states |
| POS-26 | Responsive and keyboard interactions |
| POS-27 | Error codes and trace correlation |
| POS-28 | Legacy PHP replacement compatibility |
| POS-29 | Production build and plugin packaging |
| POS-30 | CI/CD and complete regression suite |

Scoring per item:

- 0: Missing or failed.
- 1: Placeholder.
- 2: Partial implementation.
- 3: Implemented with important gaps.
- 4: Implemented with limited verification.
- 5: Verified through executed acceptance tests.

Maximum score: 150 if all criteria are applicable.

For genuinely unsupported features, mark N/A with justification and calculate the normalized score using applicable criteria.

Do not mark existing broken features as N/A.

Do not mark unverified features as PASS.

## 17. ARCHITECTURE CONFORMANCE GATES

Enforce:

- One canonical source for each business rule.
- One canonical public API client.
- One canonical shared component for each reusable interaction.
- No unapproved private imports.
- No duplicated UI frameworks.
- No circular dependencies.
- No obsolete PHP execution paths.
- No duplicate handwritten JavaScript equivalents of TypeScript source.
- No direct privileged API access from untrusted frontend code.
- No untested financial mutation.
- No unexplained CI failures.

Measure component reuse across all applicable views.

Target: 100% applicable shared component reuse or explicitly approved domain-specific extensions.

Do not calculate reuse by counting import statements alone.

## 18. SAFE MIGRATION AND ROLLBACK

Execute migration through small, reviewable pull requests.

For every migration:

1. Identify the existing implementation.
2. Record its consumers.
3. Capture current behavior.
4. Create characterization tests.
5. Implement or reuse the canonical replacement.
6. Migrate consumers incrementally.
7. Verify API compatibility.
8. Verify business equivalence.
9. Remove obsolete implementation only after verification.
10. Run the complete relevant test suite.
11. Document rollback procedures.

Use temporary compatibility adapters where necessary.

Remove temporary adapters once migration is complete and verified.

Do not maintain permanent parallel implementations.

## 19. REQUIRED DELIVERABLES

Create or update equivalent documents in the existing documentation structure:

- Architecture audit.
- Architecture scoreboard.
- API contract registry.
- Legacy migration matrix.
- Shared View Framework specification.
- Component registry.
- POS acceptance checklist.
- Error registry.
- Regression knowledge base.
- Migration roadmap.
- Architecture decision records.
- Test and CI evidence report.

Avoid creating duplicate documentation when an equivalent document already exists.

## 20. EXECUTION ORDER

P0 — Audit and Safety

- Verify main SHA.
- Inventory runtime code.
- Establish baseline scores.
- Reproduce CI.
- Identify critical risks.
- Protect API contracts and financial workflows with tests.

P1 — Architecture Foundation

- Consolidate API access.
- Establish dependency boundaries.
- Define shared contracts.
- Establish error and trace standards.

P2 — View Framework

- Consolidate existing components.
- Standardize forms, lists, dialogs and sheets.
- Establish POS-specific reusable views.
- Migrate feature views incrementally.

P3 — Legacy Elimination

- Migrate verified active legacy implementations.
- Remove verified obsolete PHP.
- Consolidate handwritten JavaScript into TypeScript where justified.
- Preserve required WordPress integration and distribution artifacts.

P4 — Certification

- Execute all applicable POS acceptance tests.
- Execute security and integration tests.
- Verify Open-Kế Toán compatibility.
- Verify production packaging.
- Update the final scoreboard.
- Prepare reviewable pull requests.

## 21. REFLECTION AFTER EVERY PHASE

Answer:

- What existing functionality was reused?
- What duplicated code was removed?
- Which PHP code remains and why?
- Which JavaScript is generated versus handwritten?
- Did any API contract change?
- Did any business result change?
- What regression risks remain?
- Which tests were actually executed?
- Did the application become simpler?
- Did we introduce unnecessary abstractions?
- What is the current score?
- What blocks the next phase?

Report before/after metrics:

- Active PHP files and lines.
- Active handwritten JavaScript files and lines.
- TypeScript source files and lines.
- Verified dead code removed.
- Duplicate components.
- Shared component adoption.
- API contract coverage.
- Regression test results.
- Bundle size.
- Critical interaction performance.

Exclude generated and vendor code from source simplification metrics.

## 22. FINAL HARD GATES

The project cannot be certified solely by achieving a high architecture score.

All of the following must be satisfied:

- No known critical financial regression.
- No duplicate financial transaction caused by frontend behavior.
- No broken required API contract.
- No authorization bypass.
- No exposed secrets.
- No unexplained CI failure.
- No required WordPress functionality removed.
- All applicable critical acceptance tests pass.
- Production plugin package builds successfully.
- Rollback is documented.
- Final score is supported by reproducible evidence.

## 23. FIRST ACTION

Begin with PHASE 0 only.

Inspect the repository and produce:

1. Current architecture map.
2. Current score out of 100.
3. Individual POS acceptance scores.
4. PHP and JavaScript classification.
5. API and business regression risks.
6. Existing reusable View components.
7. Proposed target architecture.
8. Prioritized migration roadmap.
9. Estimated complexity of each phase.
10. Exact files proposed for modification.

Do not perform destructive changes during the initial audit.

Wait for approval of the baseline and migration roadmap before beginning implementation.

FINAL PRINCIPLE:

The goal is not to maximize TypeScript percentage or minimize PHP percentage.

The goal is a smaller, cleaner, safer and more maintainable POS application with a standardized View Framework, stable business logic, verified API compatibility and a minimal necessary WordPress integration layer.