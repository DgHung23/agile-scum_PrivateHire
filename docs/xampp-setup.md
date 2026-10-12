# XAMPP set-up (Task T1.7, DoD C6)

Every Developer uses the same local server so that the same PHP version runs everywhere.

1. Install XAMPP for Windows with **PHP 8** (Apache, MySQL/MariaDB, PHP).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Check the version in a terminal: `C:\xampp\php\php.exe -v` (all four machines must show the same PHP 8 version).
4. Clone the repository, then create the database from the repository folder:
   ```
   C:\xampp\php\php.exe database\install.php --fresh
   ```
5. If the MySQL `root` user has a password, copy `config/config.local.example.php` to `config/config.local.php` and set it. That file is ignored by Git.
6. Run the site with the built-in server:
   ```
   C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public public\index.php
   ```
   or add an Apache alias to the `public` folder and open `http://localhost/privatehire`.
