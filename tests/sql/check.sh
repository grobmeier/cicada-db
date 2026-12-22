#!/bin/sh
set -eu
for driver in sqlite mysql pgsql; do
    php tests/sql.php "$driver"
done
php tests/sql.php mysql native
for driver in sqlite mysql pgsql; do
    php tests/sql/bench.php "$driver"
done
