#!/bin/sh
# Eigene MariaDB nur für Tests: sh mariadb.sh <leerer Ordner>. Nur über den Socket <Ordner>/s erreichbar (kein Netz), Datenbank „wp“, läuft im
# Vordergrund, bis sie beendet wird. Ende mit 77, wenn MariaDB nicht installiert ist (dann überspringen sich die Tests).
set -eu
ordner=$1
PATH=$PATH:/usr/sbin:/sbin
if ! command -v mariadbd >/dev/null || ! command -v mariadb-install-db >/dev/null; then exit 77; fi
wer=$(id -un)
mkdir -p "$ordner/daten"
mariadb-install-db --no-defaults --user="$wer" --datadir="$ordner/daten" --auth-root-authentication-method=normal --skip-test-db --innodb-use-native-aio=0 >"$ordner/einrichten.log" 2>&1
cat >"$ordner/anfang.sql" <<'SQL'
CREATE DATABASE IF NOT EXISTS wp CHARACTER SET utf8mb4;
CREATE TABLE IF NOT EXISTS wp.wp_options (option_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, option_name VARCHAR(191) NOT NULL DEFAULT '', option_value LONGTEXT NOT NULL, autoload VARCHAR(20) NOT NULL DEFAULT 'yes', UNIQUE KEY option_name (option_name)) ENGINE=InnoDB;
CREATE USER IF NOT EXISTS 'ohneanlegen'@'localhost' IDENTIFIED BY '';
GRANT SELECT, INSERT, UPDATE, DELETE ON wp.* TO 'ohneanlegen'@'localhost';
SQL
exec mariadbd --no-defaults --user="$wer" --datadir="$ordner/daten" --socket="$ordner/s" --pid-file="$ordner/pid" --skip-networking --init-file="$ordner/anfang.sql" --innodb-use-native-aio=0 --innodb-buffer-pool-size=32M --innodb-flush-log-at-trx-commit=2 >"$ordner/mariadb.log" 2>&1
