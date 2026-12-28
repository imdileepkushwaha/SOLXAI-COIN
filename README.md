# Yuvan Crypto Trading (PHP + MySQL)

PHP admin panel for **Yuvan Crypto Trading** using local database **`solxaicoin_db`**.

## Requirements

- PHP 8.0+ (PDO MySQL)
- MySQL 5.7+ / MariaDB
- Apache / Nginx (or XAMPP / WAMP / Laragon)

## Setup

### 1. Copy project

Put this folder in your web root, e.g.:

- XAMPP: `C:\xampp\htdocs\mlm-plan`
- Or keep path and point virtual host / alias to this folder

### 2. Install database

This install is already set up. `config/install.lock` is present and `install.php` has been removed. Change the default admin / Super Admin passwords from Settings before going live.

For a fresh server, import the SQL dump and set passwords from Super Admin / Admin settings:

```bash
mysql -u root -p < sql/binarymlm_db.sql
```

Update `config/database.php` if needed:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'solxaicoin_db');
define('DB_USER', 'root');
define('DB_PASS', '');
```

### 3. Login

URL: `http://localhost/mlm-plan/admin/login.php`

Default after installer:

| Field    | Value     |
|----------|-----------|
| Username | `admin`   |
| Password | `admin123`|

## Features

| Module        | Description                                      |
|---------------|--------------------------------------------------|
| Dashboard     | Members, commissions, wallets, today’s joins     |
| Members       | List, search, add, activate/deactivate, profile  |
| Binary Tree   | Genealogy view (left / right legs)               |
| Packages      | CRUD + BV amounts                                |
| Commissions   | Manual add, pay pending, filter by type/status   |
| Withdrawals   | Approve / reject / mark paid                     |
| Reports       | Date-range joins, package sales, top earners     |
| Settings      | Company, commission %, currency, admin password  |

## Folder structure

```
├── admin/           # Admin pages
├── assets/css/      # Styles
├── assets/js/       # Scripts
├── config/          # DB config
├── includes/        # Header / footer
├── sql/             # Schema + seed
├── config/install.lock  # Marks this install as complete
└── index.php        # Public landing page
```

## Notes

- New members under a sponsor are placed on the chosen **left/right** leg (first free slot).
- Referral commission uses `referral_commission_percent` from Settings when a package is selected.
- Sample root member: `MLM00001` / `rootuser` (password set by installer: `member123`).
