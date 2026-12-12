# Data model benchmark

Compares ways to store the language of a post:

| Model | Language | Translation group |
|---|---|---|
| `tax` | `wp_language` term; no term = default language (Lang v0.1) | `wp_translation_group` term |
| `taxall` | `wp_language` term on every post, default language too | `wp_translation_group` term |
| `col` | `wp_posts.post_locale` column, index `(post_type, post_status, post_locale, post_date, ID)` | `wp_posts.post_translation_group` column, indexed |

Results and conclusions: [docs/benchmark-data-model.md](../docs/benchmark-data-model.md).

## Requirements

- MySQL 8 (or MariaDB 10.6+), PHP 8.1+ with mysqli, WP-CLI.
- A fresh WordPress install with Lang active. Its `wp-config.php` must read the database name from the environment, so one install can run against every generated database:

  ```php
  define( 'DB_NAME', getenv( 'BENCH_DB' ) ?: 'wp' );
  define( 'SAVEQUERIES', true );
  define( 'WP_REDIS_PREFIX', getenv( 'BENCH_DB' ) ?: 'wp' );
  ```

- For the persistent object cache runs: Redis and the `object-cache.php` drop-in of the [Redis Object Cache](https://github.com/rhubarbgroup/redis-cache) plugin (`includes/object-cache.php`).

## Run

```sh
# 1. Generate the databases (copies the schema and options of the `wp` database).
for n in 10000 100000 500000; do
  for l in 3 10; do
    for m in tax taxall col; do
      php bench/generate.php --source=wp --db=bench_$((n/1000))k_${l}_$m --posts=$n --languages=$l --model=$m
    done
  done
done

# 2. Run every case on every database, without and with Redis.
bench/run.sh /path/to/wordpress /path/to/redis-cache/includes/object-cache.php results.jsonl

# 3. Turn the results into Markdown tables.
php bench/report.php results.jsonl
```

`generate.php` writes straight to MySQL (`wp_insert_post()` would take hours for 500k posts). The content is the same in every model with the same size and number of languages: every translation group has a post in the default language and each other language with a 50% chance; 85% posts, 15% pages; 90% published; 30 categories; three meta keys per post.

`run.php` measures, per case, the median of `BENCH_RUNS` runs (default 15):

- `ms`: wall time of the PHP call (WP_Query and everything it does).
- `sql_ms` / `main_ms`: time of all queries / of the main query (`SAVEQUERIES`).
- `queries`: number of queries.
- `explain`: `EXPLAIN` of the main query (runs without object cache only).

With `BENCH_CACHE=none` the object cache is flushed before every run (a request on a site without a persistent cache). With `BENCH_CACHE=redis` the cache is primed once and every run starts with an empty runtime cache, so reads come from Redis. Write cases run in a transaction that is rolled back.
