# PrivateHire Cars - online minicab booking prototype

COMP1807 Agile Development with Scrum, group coursework. A web prototype of the PrivateHire Cars
booking system: a customer app and a staff app that share one back end and one database (NFR-09).

- **Stack:** PHP 8 with a hand-written MVC structure, MySQL/MariaDB, run on **XAMPP** (Apache + MySQL).
- **No real money or messages:** card, PayPal, SMS, email and GPS are simulated behind adapter classes
  (DoD S8). Messages appear in *Dev tools > Simulated inbox*.

## Install and run (Windows + XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Create the database with the seed data:
   ```
   C:\xampp\php\php.exe database\install.php --fresh
   ```
   (`--fresh` drops and rebuilds the `privatehire` database. If your MySQL root user has a
   password, copy `config/config.local.example.php` to `config/config.local.php` and set it.)
3. Run the site:
   ```
   C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public public\index.php
   ```
   then open http://127.0.0.1:8000

## Demo accounts (password for all: `Password123`)

| App | Role | Log in with |
|---|---|---|
| Customer app | Customer (online) | `alice@example.test` or `07700 900201` |
| Staff app (`/staff/login`) | Call Centre Staff | `callcentre@privatehire.test` |
| Staff app | Control Centre | `control@privatehire.test` |
| Staff app | Driver | `driver1@privatehire.test` ... `driver12@privatehire.test` |
| Staff app | Manager | `manager@privatehire.test` |
| Staff app | Admin | `admin@privatehire.test` |

## Run the tests

```
C:\xampp\php\php.exe tests\run.php
```

Business rules are referenced by their codes (A1 to N5) and user stories by their IDs (US-xx),
as in the group report. See `docs/` for the architecture, the data model and the connector contracts,
and `CONTRIBUTING.md` for the branch and review rules.
