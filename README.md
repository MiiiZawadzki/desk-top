# desk-top

A pluggable widget dashboard. A single self-hosted page that renders a grid of
widgets, each independently placed, sized, and configured.

The design is a small **core app** plus **independent plugins**. The core handles
routing, storage, auth, and layout; it knows nothing about any specific widget.
Each widget is a self-contained plugin — its own PHP class, assets, and manifest
in one folder — discovered at boot. Adding one means dropping a folder into
`widgets/`.

## Requirements

- PHP **8.3+** with the `pdo_sqlite` extension. Some Linux distributions package
  it separately: `sudo dnf install php-pdo` on Fedora, `sudo apt install
  php-sqlite3` on Debian and Ubuntu
- [Composer](https://getcomposer.org/) — only for the migrate script and the
  test suite; the app itself has no runtime dependencies

## Setup

```bash
composer install                    # install dev tooling (PHPUnit)
php -S localhost:8000 index.php     # serve the app
```

Then open <http://localhost:8000>. The database schema is created automatically
on first boot, so no separate setup step is required for local development.

### Creating the first admin user

The app has no admin account until you provide one. Set two environment
variables on first boot and the account is created automatically:

```bash
ADMIN_EMAIL='you@example.com' ADMIN_PASSWORD='choose-a-strong-one' \
  php -S localhost:8000 index.php
```

Once at least one user exists, these variables are ignored. The password needs
at least 8 characters.

### Adding users and changing passwords

```bash
php bin/user.php add someone@example.com
php bin/user.php password someone@example.com
```

Both ask for the password. Every user has their own board. Changing a password
signs the user out everywhere.

## Configuration

Everything is configured through environment variables — none are required for a
default local setup.

| Variable         | Default                      | Purpose                                             |
| ---------------- | ---------------------------- | --------------------------------------------------- |
| `DB_DSN`         | `sqlite:data/dashboard.sqlite` | PDO DSN for the database. Point it elsewhere to use a different SQLite file. |
| `ADMIN_EMAIL`    | —                            | Email for the initial admin user (see above).       |
| `ADMIN_PASSWORD` | —                            | Password for the initial admin user.                |

## Database & migrations

Storage is SQLite by default, accessed through a small connection layer
(`src/Store/Db`) so the SQL dialect is isolated in one place. Schema changes are
versioned migrations in `src/Store/Migration/Migrations/`, named
`<UTC-timestamp>_<name>.php` (timestamp as `YYYYMMDDHHMMSS`).

Migrations run automatically on web boot (already-applied ones are skipped). For
production, run them as a one-shot step before the app serves traffic:

```bash
composer migrate           # or: php bin/migrate.php
```

To add a migration, drop a new timestamped file into
`src/Store/Migration/Migrations/` that returns a `Migration`. Never edit or
reorder an already-released one.

## Adding a widget

Each widget is a self-contained folder under `widgets/` containing a
`manifest.php`, a PHP class, and its own CSS/JS. Widgets are discovered
automatically at boot — no registration step, and no core changes.

The **`examples/Demo`** widget is the template: copy the folder to
`widgets/YourName`, then follow the patterns documented in its `manifest.php`.
The manifest is the only file the host reads to wire a plugin; adjust the four
values it calls out (`type`, `class`, `assets`, `size`).

```
examples/Demo/
├── manifest.php   plugin descriptor read by the host (type, class, assets, size)
├── Demo.php       the widget class (namespace App\Widgets\Demo)
├── demo.css       styles, loaded into the widget's Shadow DOM
└── demo.js        behaviour, loaded into the widget's Shadow DOM
```

## Testing

```bash
composer test              # or: vendor/bin/phpunit
```

Tests build a fully-migrated in-memory SQLite database
(`tests/Support/InMemoryDatabase`), so they touch no files and need no setup.

## Layout

```
index.php        HTTP entry point
bootstrap.php    wiring: session, DB connection, migrations, router
autoload.php     PSR-4 autoloader (no Composer required at runtime)
bin/migrate.php  standalone migration runner
src/             application code (Http, Store, Auth, Domain, Widget, …)
widgets/         self-contained widget plugins
examples/        a widget to copy when you write your own
public/          static assets
data/            SQLite database, logs (gitignored)
tests/           PHPUnit suite
```
