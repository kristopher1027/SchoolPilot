# SchoolPilot

**A multi-tenant school management platform for Nigerian nursery, primary, and secondary schools.**

SchoolPilot is being developed to bring school administration, academic operations, finance, and communication into one platform. The project focuses on school-specific data isolation, role-based access, and controlled academic result publication.

> **Project status:** Active development. This repository is a working software project, not a claim that every planned school-management feature is complete or production-ready. Feature availability can change as development continues.

## Product goals

- Give each school a separate workspace and data store.
- Support school administrators, academic leaders, teachers, bursars, and parents with role-appropriate access.
- Manage student and staff records, classes, subjects, sessions, and terms.
- Support attendance, assessments, result review, approval, and publication.
- Provide operational workflows for fees, expenses, payroll, library, inventory, transport, admissions, and parent communication.
- Support school identity and public-facing school information.

## Current application areas

The Laravel application contains routes and controllers for the following areas. Availability and completeness should be checked in the running application before treating an area as production-ready.

| Area | Scope |
| --- | --- |
| School and tenant access | School registration/provisioning, tenant database resolution, school-specific URLs, and tenant-aware authentication |
| Academic setup | Sessions, terms, classes, subjects, and teacher assignments |
| Students and guardians | Student records, guardian relationships, and parent portal access |
| Staff and HR | Staff records, role-based access, HR workflows, and payroll |
| Teaching and learning | Teacher dashboards, assignments, timetables, attendance, and score entry |
| Results | Score calculation, staged review/approval, report cards, and publication controls |
| Finance | Fees, payments, reconciliation, expenses, and reporting |
| School operations | Admissions, library, inventory, and transport |
| Communication | Announcements, parent notifications, and read tracking |
| School website | Public school pages, news, gallery, events, clubs, and registration workflows |
| Administration | School profile/settings, reports, and exports |

## Multi-tenancy and security

The application uses a central SQLite database for tenant metadata and separate SQLite database files for school data in the current implementation.

The UseSchoolDatabase middleware resolves the school slug, checks the central tenant registry, validates the configured database filename, switches the request to the selected tenant connection, and restores the previous connection after the request. The original Greenfield demo database has a compatibility path.

The project includes the stancl/tenancy package and tenancy configuration. Do not interpret that dependency alone as proof that every request is initialized through Stancl's standard middleware: the current web request flow also contains application-specific tenant database resolution.

Other security controls include role middleware, active-user checks, tenant-aware authentication, and parent report-card access restrictions. These controls require ongoing automated testing and security review.

**Important:** database separation is one part of tenant isolation. Production use also requires careful review of authorization, file storage, queues, caches, backups, logging, and deployment configuration.

## Technology

| Area | Technology |
| --- | --- |
| Backend framework | Laravel 13 |
| Language/runtime | PHP 8.3+ |
| Tenancy dependency | stancl/tenancy 3.x, alongside application-specific tenant resolution |
| Current tenant storage | SQLite database files |
| Frontend | Laravel Blade and Tailwind CSS |
| Authentication | Laravel session authentication with a school guard |
| Tests | PHPUnit / Laravel test suite |
| Deployment | Render (demo deployment) |

The dependency versions are defined in schoolpilot/composer.json. Check that file for the exact current constraints.

## Repository layout

The Laravel application lives in the schoolpilot/ directory:

```text
SchoolPilot/
├── README.md
└── schoolpilot/
    ├── app/
    ├── bootstrap/
    ├── config/
    ├── database/
    ├── docs/
    ├── resources/
    ├── routes/
    ├── tests/
    ├── composer.json
    └── artisan
```

## Getting started

### Requirements

- PHP 8.3 or newer
- Composer
- Node.js and npm
- SQLite for the current local tenant-database setup

### Install dependencies

```bash
cd schoolpilot
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
```

Configure the environment for your local database and tenant database directory before running migrations or creating a school. Use the repository's current environment example and deployment documentation as the source of truth for required variables.

### Run the application

```bash
php artisan serve
```

Run the test suite:

```bash
php artisan test
```

If running the tests locally, use a test environment and never point test commands at a live school database.

## Demo

The project has a hosted demo:

- [SchoolPilot demo](https://schoolpilot-demo.onrender.com)

A demo environment is for evaluation and may not have the same persistence, capacity, or operational guarantees as a production school deployment.

## Production email delivery

School registration sends the first school administrator a 48-hour account activation link. A production deployment must use a real delivery mailer; Laravel's `log` and `array` mailers do not deliver messages.

Configure the following Render environment variables with credentials from an email provider such as SMTP, Resend, Postmark, or Amazon SES:

- `APP_ENV=production`
- `APP_URL=https://your-schoolpilot-domain.example` (use the actual public HTTPS domain)
- `MAIL_MAILER=smtp` (or a correctly configured supported provider)
- `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, and `MAIL_PASSWORD` as supplied by the provider
- `MAIL_SCHEME` as required by the provider (for example, `tls` or `smtps`)
- `MAIL_FROM_ADDRESS` set to a verified sender address
- `MAIL_FROM_NAME=SchoolPilot`

Do not commit provider credentials. After changing Render environment variables, redeploy/restart the service so Laravel loads the updated configuration. Confirm delivery using a real test mailbox before approving school registrations. Production activation rejects log-only mail transports and failover chains that can silently fall back to logging.

## Development practices

The project is developed incrementally, with emphasis on:

- Tenant isolation and authorization boundaries
- Automated feature and regression tests
- Safe handling of school and student information
- Consistent database migrations and tenant provisioning
- Clear workflows for academic review and result publication
- Usable interfaces for school administrators, staff, and parents

## Roadmap

The next improvements should be driven by verified gaps in the application and test suite, including:

- Completing and documenting tenant onboarding and lifecycle management
- Strengthening tenant isolation across files, queues, cache, and backups
- Expanding end-to-end coverage for finance, payroll, attendance, and parent workflows
- Improving deployment observability, recovery, and production operations
- Maintaining accurate setup and administrator documentation

## Author

**Christopher Okoh**

- [GitHub](https://github.com/kristopher1027)
- [LinkedIn](https://www.linkedin.com/in/christopher-okoh-391933430/)
- [Portfolio](https://christopher-okoh.vercel.app/)
- [Email](mailto:xtopher1027@gmail.com)

---

*Built through practical iteration, testing, and continuous learning.*
