#!/usr/bin/env bash
# Runs bench/run.php against every generated database, with and without a
# persistent object cache. See bench/README.md.
#
# Usage: bench/run.sh /path/to/wordpress /path/to/object-cache.php results.jsonl [db-filter]
set -euo pipefail

WP_ROOT=$1
DROPIN=$2
OUT=$3
FILTER=${4:-bench_}
HERE=$(cd "$(dirname "$0")" && pwd)

DBS=$(mysql -h127.0.0.1 -uroot -proot -N -e "SHOW DATABASES LIKE '${FILTER}%'" 2>/dev/null || \
      docker exec db mysql -uroot -proot -N -e "SHOW DATABASES LIKE '${FILTER}%'" 2>/dev/null)

for db in $DBS; do
	model=${db##*_}
	for cache in none redis; do
		if [ "$cache" = redis ]; then
			cp "$DROPIN" "$WP_ROOT/wp-content/object-cache.php"
		else
			rm -f "$WP_ROOT/wp-content/object-cache.php"
		fi
		BENCH_DB=$db BENCH_MODEL=$model BENCH_CACHE=$cache BENCH_OUT=$OUT \
			wp --path="$WP_ROOT" --allow-root eval-file "$HERE/run.php" >/dev/null
		echo "done: $db $cache"
	done
done
rm -f "$WP_ROOT/wp-content/object-cache.php"
