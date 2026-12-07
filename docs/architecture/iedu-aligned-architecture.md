# SchoolPilot — iEdu-Aligned Product and Architecture Blueprint

**Status:** Architecture baseline for incremental implementation  
**Product reference:** [iEdu official documentation](https://www.iedu.ng/documentation)  
**Repository:** Laravel application in `schoolpilot/`

## 1. Product objective

SchoolPilot is a multi-tenant SaaS school operating platform for Nigerian nursery, primary, and secondary schools. The product should provide a complete school workspace rather than a collection of disconnected CRUD screens.

The iEdu documentation is the primary product reference for:
- school self-registration and onboarding;
- isolated school portals with school-specific URLs;
- role-specific admin, teacher, parent, and student experiences;
- Nigerian academic and grading workflows;
- fees, payments, reports, and parent engagement;
- CBT, assessment authoring, and automatic grading;
- mobile-responsive, cloud-hosted operation.

SchoolPilot must implement its own code, workflows, visual identity, and data model. This blueprint describes functional alignment, not copying proprietary implementation.

## 2. Product surfaces

### Public SchoolPilot platform
- Product landing page and feature overview.
- School registration and onboarding.
- Login and password recovery.
- Plan, subscription, and support information.
- Public school lookup / portal entry.

### School workspace
Each tenant receives a branded workspace and school-specific entry URL. The initial path-based URL (`/school/{slug}`) remains supported. Subdomain and custom-domain routing are a target capability and must be introduced with host validation, domain verification, HTTPS, and tenant-resolution tests.

### Role-specific portals
- Platform super administrator: tenant lifecycle, plans, platform operations, support, and platform-wide reporting.
- School administrator / principal: school configuration and oversight.
- Academic leaders: curriculum, assignments, score review, approvals, and reporting.
- Teachers: assigned classes and subjects, attendance, lesson delivery, assignments, and assessments.
- Bursar: invoices, payments, receipts, debtors, refunds, and financial reports.
- Parents: only their linked children's attendance, results, fees, and school communication.
- Students: their own timetable, learning materials, assignments, CBT, attendance, and results.

Roles must be enforced server-side. A hidden navigation item is not an authorization control.

## 3. Target logical architecture

```text
Users and public visitors
        |
        v
Public website / school portal / responsive web app / APIs
        |
        v
Host and tenant resolver
  - validated school slug or verified domain
  - active tenant check
  - tenant context for the request
        |
        +-------------------------------+
        |                               |
        v                               v
Central control plane              Tenant application
  - tenant registry                  - role-specific workflows
  - domains and status               - academic services
  - plans/subscriptions               - finance services
  - platform admins                   - people and school operations
  - provisioning records              - learning and CBT
  - platform audit                    - tenant audit trail
        |                               |
        v                               v
Central database                  One isolated database per school
        |                               |
        +---------------+---------------+
                        |
                        v
              Shared infrastructure
       queues / cache / notifications / file storage
       backups / monitoring / audit / scheduled jobs
```

This is a logical architecture. It does not imply that every component is already implemented or deployed.

## 4. Tenancy and data ownership

### Control plane (central database)
Owns only platform-level information:
- tenant identity, slug, status, and database locator;
- verified domains and routing metadata;
- subscription plan, billing status, and entitlements;
- provisioning state and platform-level audit records;
- platform administrator identities.

### Tenant data plane (one database per school)
Owns school operational information:
- users and school roles;
- students, guardians, staff, and alumni;
- sessions, terms, classes, subjects, and teacher assignments;
- attendance, assignments, assessments, CBT attempts, scores, and results;
- fee structures, invoices, payments, receipts, expenses, and payroll;
- library, inventory, procurement, transport, events, and communication;
- school settings, branding, and public website content.

A tenant must never select its database using an unchecked request value. The resolver must look up an active tenant in the central registry and use only the registered database locator. Unknown, suspended, malformed, or unavailable tenants must fail closed.

### Current implementation
The repository currently uses:
- a central SQLite connection for the tenant registry and shared platform data;
- separate SQLite database files under the configured tenant directory;
- custom `UseSchoolDatabase` middleware for path-based tenant resolution;
- tenant models pinned to the `tenant_sqlite` connection;
- explicit tenant provisioning through `SchoolCreateCommand`.

The repository also includes `stancl/tenancy`, a tenancy service provider, and tenancy configuration. The current web request flow uses the custom middleware. These mechanisms must not be mixed casually: before enabling Stancl's request initialization, define and test one authoritative tenant lifecycle and connection-switching strategy.

For production, the storage engine and hosting design must be validated against durable storage, backup/restore, concurrency, operational cost, and deployment requirements. The current SQLite-file setup is the existing implementation, not an automatic production-readiness guarantee. A migration to a managed relational database with database-per-tenant isolation should be evaluated before broad production onboarding.

## 5. Request lifecycle and security invariants

For every tenant request:

1. Accept a tenant slug or host only from a supported, validated route/host mapping.
2. Resolve the tenant record from the central control plane.
3. Reject unknown or inactive tenants before tenant data access.
4. Resolve the database locator from trusted central metadata, never by concatenating untrusted input into a filesystem path.
5. Switch tenant database context before tenant authentication and model queries.
6. Bind the authenticated session to the tenant identity; a session for school A must not authenticate against school B.
7. Apply active-user checks and server-side role/permission authorization.
8. Scope parent and student access to explicitly linked records.
9. Restore database and authentication context in a guaranteed cleanup path, including exceptions.
10. Record security-sensitive actions and state transitions in an auditable way.

Additional invariants:
- Platform administrators and school users use separate authentication boundaries.
- Tenant-owned files must be stored and retrieved within tenant-scoped paths.
- Queue jobs must carry an explicit tenant identity and initialize the correct context when executed.
- Cache keys must include tenant identity for tenant-owned data.
- Shared sessions, queues, and cache infrastructure must not cause tenant data leakage.
- Backups and restore operations must identify the tenant and be tested independently.
- Public verification links must disclose only the minimum information required to verify a document.

## 6. Core domain modules

| Domain | Required workflows |
| --- | --- |
| Onboarding | School registration, slug/domain reservation, admin creation, provisioning status, welcome and recovery flows |
| People | Student admission/lifecycle, guardians, staff/HR, alumni, bulk import/export |
| Academics | Sessions, terms, sections, classes, subjects, curriculum, grading scales |
| Teaching | Teacher assignments, timetable, lesson notes, assignments, submissions |
| Attendance and safety | Daily attendance, corrections/audit, check-in/out, exeat and movement records |
| Assessment | Question bank, CBT authoring, scheduling, attempts, auto/manual marking, gradebook integration |
| Results | Score entry, staged approvals, publication, report cards, broadsheets, transcripts |
| Finance | Fee setup, invoicing, payments, receipts, reconciliation, debtors, refunds, expenses, accounting |
| Parent/student engagement | Role-specific portals, notices, messaging, notifications, secure child linking |
| Operations | Payroll, library, inventory, procurement, transport, events, canteen/bookstore as product scope matures |
| Platform | Super-admin, tenant lifecycle, plans, entitlements, billing, support, platform analytics |

A module is not complete merely because a table or menu item exists. Completion requires validation, authorization, business rules, user interface, tests, audit behavior, and operational handling.

## 7. School onboarding lifecycle

Target lifecycle:

1. Visitor submits school and administrator details.
2. Validate school identity, contact information, and unique slug/domain.
3. Create a central tenant record in a pending/provisioning state.
4. Provision the isolated tenant database and run tenant migrations.
5. Seed required defaults: academic configuration, grading defaults, roles/permissions, and settings.
6. Create the initial school administrator.
7. Verify provisioning and record an auditable success/failure result.
8. Activate the tenant and send a secure welcome/setup link.
9. Allow the administrator to complete school branding and configuration.
10. Support suspension, reactivation, export, backup, and controlled deprovisioning.

Provisioning must be idempotent or safely recoverable. Partial failure must not leave an active tenant with a missing or incomplete database.

## 8. Architecture decisions and open decisions

| Topic | Baseline decision |
| --- | --- |
| Framework | Keep the existing Laravel application while product gaps are closed |
| Current tenant routing | Preserve tested `/school/{slug}` routing |
| Tenant isolation | Database-per-school remains the target |
| Current database engine | SQLite files remain the current implementation |
| Production database | Evaluate managed PostgreSQL/MySQL and durable operations before scale |
| Tenant resolver | Keep one authoritative resolver; do not activate a second resolver without an explicit migration |
| Authentication | Separate platform identity from tenant identity; enforce tenant-bound sessions |
| Authorization | Server-side role and permission checks, with least privilege |
| UI | Responsive, role-specific school workspaces with consistent navigation |
| API | Add versioned APIs where mobile/PWA or integrations require them |
| Observability | Central operational monitoring with tenant-aware, privacy-safe logs |

Open decisions requiring evidence before implementation:
- production database engine and Render-compatible durable storage;
- domain ownership and verification workflow;
- subscription provider, billing model, and entitlement enforcement;
- email, SMS, and payment gateway providers;
- tenant-aware object storage and retention policy;
- migration/restore strategy for existing SQLite tenant files.

## 9. Incremental implementation roadmap

### Phase A — Foundation verification
- Confirm tenant request lifecycle and middleware order.
- Verify login, logout, refresh, password recovery, and cross-tenant session rejection.
- Verify central/tenant connection restoration on exceptions.
- Verify tenant provisioning rollback and retry behavior.
- Verify cache, queue, session, file, and backup isolation.
- Confirm production persistence and restore behavior.

### Phase B — Platform onboarding
- Build public registration workflow.
- Move provisioning from command-only operation to a validated application workflow.
- Add tenant status, domain mapping, and welcome/setup flow.
- Add platform super-admin tenant management.

### Phase C — School workspace and people
- Complete school setup and branding.
- Complete student and guardian lifecycle.
- Complete staff management and granular permission administration.
- Build parent and student portal experiences.

### Phase D — Academic delivery
- Complete timetable, curriculum, lessons, assignments, attendance, CBT attempts, grading, approval, and report publication.

### Phase E — Finance and operations
- Complete fees, accounting, payment integrations, payroll, library, inventory, procurement, transport, and school-life services.

### Phase F — SaaS operations
- Plans, subscriptions, entitlements, billing, support, analytics, observability, disaster recovery, privacy, and security hardening.

## 10. Delivery and acceptance standards

Every implementation slice should:
- be delivered through a focused pull request;
- include tenant-isolation and authorization regression tests where relevant;
- include validation and failure-path tests;
- avoid breaking existing Greenfield/demo workflows;
- pass the full automated test suite and syntax/build checks;
- document any migration, environment variable, or deployment requirement;
- be merged only after review and green CI.

## Reference

- [iEdu School Management System — Official User Guide](https://www.iedu.ng/documentation)
