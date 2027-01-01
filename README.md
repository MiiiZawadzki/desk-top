# Desk-Top

A small self-hosted dashboard made of widgets. Place them on a grid, resize them
and set each one up the way you like.

![A board with a clock, weather, a todo list and a coin flip](docs/board-light.png)

- **Widgets:** clock, weather, todo list and coin flip
- **Your own layout:** drag, resize, hide and configure every widget
- **Accounts:** every user has their own board
- **Light and dark theme**, on desktop and phone
- **Simple to run:** plain PHP and SQLite, no framework and no build step
- **Easy to extend:** a widget is one folder

<details>
<summary>Dark theme and edit mode</summary>

![Dark theme](docs/board-dark.png)
![Edit mode](docs/edit-mode.png)

</details>

## Run with Docker

```bash
docker run -d --name desk-top -p 8080:80 -v desk-top-data:/app/data \
  ghcr.io/miiizawadzki/desk-top:latest

docker exec -it desk-top php bin/user.php add you@example.com
```

The second command asks for a password. Then open <http://localhost:8080> and
sign in.

Everything the app saves is in the `desk-top-data` volume, so you can replace the
container without losing it:

```bash
docker pull ghcr.io/miiizawadzki/desk-top:latest
docker stop desk-top
mkdir desk-top-backup                             # a copy, just in case
docker cp desk-top:/app/data/. desk-top-backup
docker rm desk-top
```

Then run the first command again. The database updates itself on start.

The image is built for `linux/amd64`. On the internet, put the app behind a proxy
that adds HTTPS, such as Caddy or Traefik.

## Run without Docker

You need PHP **8.3+** with the `pdo_sqlite` extension. Some Linux distributions
package it separately: `sudo dnf install php-pdo` on Fedora, `sudo apt install
php-sqlite3` on Debian and Ubuntu.

```bash
git clone https://github.com/MiiiZawadzki/desk-top.git
cd desk-top
php bin/user.php add you@example.com
php -S localhost:8000 index.php
```

Then open <http://localhost:8000>.

## Users

There is no sign-up page. Add users and change passwords from the command line:

```bash
php bin/user.php add someone@example.com
php bin/user.php password someone@example.com
```

Passwords need at least 8 characters. Changing one signs the user out everywhere.

## Settings

All settings are optional environment variables.

| Variable         | Default                        | Purpose                            |
| ---------------- | ------------------------------ | ---------------------------------- |
| `DB_DSN`         | `sqlite:data/dashboard.sqlite` | Use a different SQLite file        |
| `ADMIN_EMAIL`    | —                              | Email of the first user            |
| `ADMIN_PASSWORD` | —                              | Password of the first user         |

`ADMIN_EMAIL` and `ADMIN_PASSWORD` are for automatic installs. They create the
first user on start and are ignored once any user exists.

The weather widget gets its data from [Open-Meteo](https://open-meteo.com/). It
needs no key, but the server must be able to reach the internet.

## Write your own widget

A widget is a folder in `widgets/`. The app finds it by itself. The smallest one
has two files:

`widgets/Hello/manifest.php`

```php
<?php
return [
    'type'   => 'hello',                            // unique id
    'class'  => \App\Widgets\Hello\Hello::class,
    'assets' => ['css' => [], 'js' => []],          // files in this folder
    'size'   => ['w' => 3, 'h' => 2],               // columns x rows
];
```

`widgets/Hello/Hello.php`

```php
<?php
declare(strict_types=1);

namespace App\Widgets\Hello;

use App\Widget\WidgetInterface;

final class Hello implements WidgetInterface
{
    public static function type(): string
    {
        return 'hello';                             // same as in manifest.php
    }

    public static function label(): string
    {
        return 'Hello';
    }

    /** The settings form is made from this. Field types: text, select. */
    public static function configSchema(): array
    {
        return ['name' => ['type' => 'text', 'label' => 'Name', 'default' => 'world']];
    }

    public function render(array $config): string
    {
        $name = htmlspecialchars($config['name'] ?? 'world', ENT_QUOTES);

        return "<p style=\"padding: 20px\">Hello, {$name}!</p>";
    }
}
```

Reload the page and add it from **Edit → + Widget**.

When you need more, implement one of these in `src/Widget/`:

| Interface                | Use it for                                          |
| ------------------------ | --------------------------------------------------- |
| `DataWidgetInterface`    | Data from the server, such as the weather           |
| `ActionWidgetInterface`  | Saving changes, such as adding a task               |
| `CleanupWidgetInterface` | Deleting the widget's own data when it is removed   |

[`examples/Demo`](examples/Demo) is a bigger example with settings, server data,
CSS and JavaScript. Copy it to `widgets/Demo` to try it. Each widget lives in its
own Shadow DOM, so its styles can't affect the rest of the page.

## Development

```bash
composer install    # PHPUnit, the only dependency
composer test
```

The tests use an in-memory database and need no setup.

```
index.php        entry point
bootstrap.php    connects everything: session, database, router
bin/             command line tools: users, migrations
src/             the app
widgets/         the widgets
examples/        a widget to copy when you write your own
public/          styles, scripts and icons
data/            database and log, not in Git
tests/           PHPUnit tests
```

Database changes are migrations in `src/Store/Migration/Migrations/`, named
`<YYYYMMDDHHMMSS>_<name>.php`. New ones run on the next start, or with
`composer migrate`. Never edit one that is already released.
