# CAPTrack: Cross-Team ACM Operations Management System

CSE327 (Software Engineering), North South University, Fall 2026.

CAPTrack tracks every sponsor of the NSU ACM Student Chapter's CAP Force from the first deal conversation to the end of the event (8 to 12 December 2026). Four teams use it: Corporate negotiates the deal, Admin secures the university approvals and gate passes, Provision plans setup and the event-day gate, and the Coordinator watches all three.

Built with Laravel 12 (PHP 8.3), Livewire + Volt + Flux UI, Tailwind CSS, SQLite and PHPUnit.

## How a sponsor moves

Negotiation, Approval, Logistics, Ready, On campus, Completed (or Cancelled). Each move happens by itself when the checks for the stage pass, and the next team is told.

## Design patterns (hand-written, in `app/Patterns/`)

| Pattern | Where | What it does here |
| --- | --- | --- |
| Singleton | `Singleton/ActivityLogger` | One shared logger for every action |
| Builder | `Builder/SponsorBuilder` | Builds a new sponsor's data step by step |
| Adapter | `Adapter/EloquentSponsorAdapter`, `ArraySponsorData` | One standard way to read a sponsor, from the database or a test array |
| Composite | `Composite/*` | Stage checklists made of single rules and nested groups |
| Factory Method | `Factory/ApprovalFactory` | The right approval object for each office, each with its own submit rule |
| Facade | `Facade/StageTracker` | One call that returns the next stage and what is missing |
| Observer | `Observer/*` | Stage changes are logged and announced to the next team |
| Proxy | `Proxy/*` | Checks the member's team before any action runs (replaces Laravel Policies) |

## Run it

```
git clone https://github.com/afraibnat-16/CSE327-Project-Cross-Team-Club-Operations-Management-System.git
cd CSE327-Project-Cross-Team-Club-Operations-Management-System
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh
php artisan db:seed --class=DemoSeeder
composer dev
```

Open the address shown (usually http://localhost:8000). Demo logins (the password is `password` for all). Each team has three members, except the Coordinator team, which has two:

| Team | Emails |
| --- | --- |
| Corporate | rafi@captrack.test, mehjabin@captrack.test, farhan@captrack.test |
| Admin | tasnim@captrack.test, ayon@captrack.test, nadia@captrack.test |
| Provision | imran@captrack.test, nusrat@captrack.test, rakib@captrack.test |
| Coordinator | sabbir@captrack.test, anika@captrack.test |

Public sign-up is turned off, because every member needs a team. The Coordinator adds, edits and switches members on or off on the Members page (`/coordinator/members`).

## Test it

```
php artisan test
vendor/bin/pint --test
```

## Team

Afra Ibnat (2423047042), Mohammad Nabil Ferdous
