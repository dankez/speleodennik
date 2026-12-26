# speleodennik

Elektronický technický denník – Speleoklub Trnava.
PHP + MySQL/MariaDB backend s React/TypeScript frontendom.

## Nastavenie

1. Skopírujte `denniky/config.example.php` na `denniky/config.php` a doplňte prístupové údaje do databázy a náhodný `setup_key` (min. 24 znakov).
2. Skopírujte `denniky/seed.example.php` na `denniky/seed.php` (alebo použite súkromný klubový seed s registrom členov a lokalít).
3. Zostavenie frontendu:
   ```bash
   cd zdrojove-subory
   npm install
   npm run build
   ```
4. Podrobný postup inštalácie a nasadenia nájdete v `NAVOD.txt`.
