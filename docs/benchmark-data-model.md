# Benchmark: language as a taxonomy or as a `post_locale` column

Open question #1 of the plan: keep the language of a post in the private `wp_language` taxonomy (v0.1), or move it to a `post_locale` column in `wp_posts`. This benchmark measures both on the queries a multilingual site runs most. Scripts and raw results: [`bench/`](../bench/README.md).

## TL;DR

- **Without a persistent object cache, the taxonomy model does not scale.** A 10-post listing in one language takes 344 ms at 500k posts with `tax_query`, and 35 ms with an indexed `post_locale` column (3 languages). Without `SQL_CALC_FOUND_ROWS` the gap is 513 ms vs 3 ms: the column lets MySQL read the 10 rows straight from the index, the join cannot.
- **Posts in the default language without a term (v0.1) are the worst case.** Listing them needs `NOT EXISTS`: 938 ms at 500k posts and 10 languages, 33× the column. Storing a term on every post cuts it to 241 ms, still 8× the column.
- **With a warm persistent object cache (Redis), the models are equal** for listings (about 1–2 ms, 0 queries). The difference comes back on every cache miss, and every post save invalidates all query caches.
- **Writes are slow in the taxonomy model only because of term counts.** Core recounts a term after every change with a `COUNT(*)` over all posts in that language: 263 ms per new post at 500k. Without the recount, both models cost about 10 ms. That part is fixable with a custom `update_count_callback`.
- **Translation lookups are fast in both** (0.5–6.5 ms), 2–4× faster with a column. Groups as terms add one `wp_terms` row per group: 187k terms at 500k posts.
- Taxonomy combined with other taxonomies or meta (`category`, `category_meta`) performs the same in both models: the category join drives those queries.

**Recommendation:** propose `post_locale` (and a `post_translation_group` column, or keep the group as a taxonomy) for core, with an index on `(post_type, post_status, post_locale, post_date, ID)`. The PHP and REST API of the plugin do not change. If the team keeps the taxonomy, three changes are required for it to be viable: a term on every post (also the default language, which also settles decision #3), a cheap `update_count_callback`, and documenting that large sites need a persistent object cache.

## Setup

| | |
|---|---|
| Machine | 4 vCPU (Xeon 2.1 GHz), 15 GB RAM, one host, no concurrency |
| Database | MySQL 8.4 (Docker), `innodb_buffer_pool_size=4G`: every data set fits in memory, so the numbers are CPU and plan costs, not disk |
| WordPress | 7.2, PHP 8.3, Lang 0.1.0, no theme or other plugins involved |
| Object cache | none, or Redis 7 with the Redis Object Cache drop-in |
| Runs | median of 11 runs per case; write cases are rolled back after each run |

Data sets: 10k, 100k and 500k posts with 3 and 10 languages, the same content in every model (fixed seed). Every translation group has a post in the default language, and each other language is present with a 50% chance. 85% posts, 15% pages, 90% published, 30 categories, 3 meta keys per post. At 500k posts and 3 languages there are 187k translation groups and 1.24M term relationships (550k in the column model).

Models:

| Model | Language | Translation group |
|---|---|---|
| `tax` | `wp_language` term; no term = default language (v0.1) | `wp_translation_group` term |
| `taxall` | `wp_language` term on every post | `wp_translation_group` term |
| `col` | `post_locale` column, index `(post_type, post_status, post_locale, post_date, ID)` | `post_translation_group` column, indexed |

Model `col` filters with a `posts_where` clause, which is what a `lang` query var in `WP_Query` would do. Models `tax`/`taxall` use `tax_query`, and the v0.1 functions (`lang_get_post_translations()`, `lang_set_post_language()`, `lang_create_translation()`).

Cases (all on `post_type=post`, 10 per page unless noted; "language" is a non-default one):

| Case | What it does |
|---|---|
| `front_listing` | Published posts in one language, newest first, with the total count (`SQL_CALC_FOUND_ROWS`). |
| `front_listing_no_count` | Same, `no_found_rows` (e.g. "latest posts" blocks, feeds, infinite scroll). |
| `front_listing_default` | Same as `front_listing`, in the default language. |
| `front_listing_page50` | Page 50. |
| `admin_list` | Posts list screen: all statuses, 20 per page. |
| `category`, `category_meta` | Category archive in one language, plus a `meta_query`. |
| `search` | Search in one language. |
| `counts_by_language` | Post counts per language and status (admin views). |
| `translations_of_post` | The translations of one post. |
| `listing_with_switcher` | `front_listing` plus the translations of each post (language switcher, hreflang). |
| `insert_post_with_language` | New post with a language. |
| `create_translation` | `lang_create_translation()`: copy a post as a draft and link it. |
| `*_no_term_count` | The same write without core's term recount. |
| `create_translation_minimal` | Taxonomy write that only touches the new post (and the source when a group is created), to separate the model from the v0.1 code. |

## Results

Time is the wall time of the PHP call (WP_Query and everything it does); `q` is the number of queries.

### Scaling: no object cache, 3 languages, `tax` (v0.1) vs `col`

| Case | 10k | 100k | 500k |
|---|---:|---:|---:|
| `front_listing` | 13.3 vs 4.2 ms | 60.5 vs 11.0 ms | 344 vs 35 ms |
| `front_listing_no_count` | 8.6 vs 3.4 ms | 59.2 vs 2.7 ms | 513 vs 3.2 ms |
| `front_listing_default` | 9.0 vs 5.4 ms | 77.2 vs 18.6 ms | 647 vs 70 ms |
| `admin_list` | 10.2 vs 5.7 ms | 67.5 vs 24.2 ms | 355 vs 115 ms |
| `category_meta` | 6.0 vs 5.0 ms | 18.9 vs 20.2 ms | 73 vs 78 ms |
| `search` | 47 vs 13 ms | 434 vs 102 ms | 2,245 vs 538 ms |
| `counts_by_language` | 12.8 vs 5.3 ms | 128 vs 50 ms | 646 vs 257 ms |
| `translations_of_post` | 5.2 vs 1.0 ms | 3.7 vs 0.9 ms | 4.9 vs 2.1 ms |
| `listing_with_switcher` | 36 vs 17 ms | 87 vs 23 ms | 361 vs 50 ms |
| `insert_post_with_language` | 20.4 vs 11.0 ms | 60.1 vs 13.6 ms | 263 vs 8.5 ms |
| … without term recount | 9.4 vs 11.0 ms | 14.5 vs 13.6 ms | 9.6 vs 8.5 ms |
| `create_translation` | 20.1 vs 4.7 ms | 67.1 vs 5.4 ms | 270 vs 5.1 ms |
| … without term recount | 14.1 vs 4.7 ms | 19.9 vs 5.4 ms | 18.4 vs 5.1 ms |

With 10 languages each language holds fewer posts, so the taxonomy joins are smaller, but the default language is a bigger share: at 500k posts `front_listing` is 134 vs 17 ms, `front_listing_default` 938 vs 29 ms, `counts_by_language` 1,220 vs 260 ms.

### Why: query plans at 500k posts, 3 languages

| Case | Model | Main query | Plan |
|---|---|---:|---|
| `front_listing_no_count` | tax | 507 ms | `posts` (type_status_date, 231k rows, temporary + filesort) > `term_relationships` (PRIMARY) |
| `front_listing_no_count` | col | 0.4 ms | `posts` (type_status_locale_date, backward index scan, stops after 10 rows) |
| `front_listing` | tax | 339 ms | `term_relationships` (222k rows, temporary + filesort) > `posts` |
| `front_listing` | col | 32 ms | `posts` (type_status_locale_date, 186k rows, index only) |
| `front_listing_default` | tax | 643 ms | `posts` (231k rows, temporary + filesort) > `NOT EXISTS` subquery |
| `front_listing_default` | col | 65 ms | `posts` (type_status_locale_date, index only) |

A `tax_query` adds a join and `GROUP BY wp_posts.ID`, so MySQL has to build every matching row, put it in a temporary table and sort it, even to return 10 rows. With the column, `ORDER BY post_date DESC LIMIT 10` reads the index in order and stops. With `SQL_CALC_FOUND_ROWS` both have to count all matches, which is why the gap there is 10× and not 160×.

### With a persistent object cache (Redis, warm), 500k posts

| Case | 3 languages: tax / col | 10 languages: tax / col |
|---|---:|---:|
| `front_listing` | 1.3 / 1.0 ms, 0q | 1.5 / 1.2 ms, 0q |
| `front_listing_default` | 1.4 / 1.1 ms, 0q | 1.0 / 1.1 ms, 0q |
| `translations_of_post` | 1.2 / 0.4 ms, 0q | 2.0 / 0.5 ms, 0q |
| `listing_with_switcher` | 10.8 / 3.5 ms, 0q | 13.9 / 5.2 ms, 0q |
| `insert_post_with_language` | 270 / 18 ms | 119 / 18 ms |
| `create_translation` | 270 / 6.8 ms | 146 / 7.1 ms |

Cached reads are equal. But WordPress invalidates every `WP_Query` cache when any post is saved (`last_changed` of `posts`), and in the taxonomy model every language or group change also invalidates term queries (`last_changed` of `terms`). On a site that publishes often, the first request for every listing after each save pays the uncached cost above.

### Data size at 500k posts

| | tax | taxall | col |
|---|---:|---:|---:|
| Database size | 801 MB | 818 MB | 722 MB |
| `wp_terms` rows | 187k | 187k | 31 |
| `wp_term_relationships` rows | 1.24M | 1.40M | 0.55M |

## Conclusions for the open decisions

1. **Taxonomy vs `post_locale`.** The column is 3–10× faster for language listings at 100k–500k posts without an object cache, and up to 160× when no total count is needed. Where another taxonomy drives the query (category archives) both models are within noise. Writes cost the same once term recounts are out of the picture. The taxonomy only wins on "no schema change", which matters for a plugin but not for a core merge. Recommendation: propose the column for core; keep the PHP/REST API unchanged so the storage can switch.
2. **Default language separate from `WPLANG`.** The benchmark backs storing the language on every post. "No term = default language" makes the default-language listing the slowest query of all (`NOT EXISTS`), and ties stored content to a setting that can change. With a column, `post_locale` is always set (a migration fills it once).
3. **Translation groups.** Small either way. A column avoids a term per group; a taxonomy keeps working if core only adds `post_locale`. Not a deciding factor.

If the taxonomy stays, for now or for good:

- Store a `wp_language` term on every post, default language included.
- Register both taxonomies with an `update_count_callback` that does not recount (counts are not shown anywhere), or defer counting. This removes 90% of the write cost at scale.
- Avoid `NOT EXISTS` and `OR` tax queries for the language.
- Document that sites with 100k+ posts need a persistent object cache.

## Caveats

- One machine, one connection, data in memory. Real servers add disk I/O and concurrency, which tend to widen the gap for full scans and temporary tables.
- Synthetic content with an even spread over five years. Search uses `LIKE`, so its numbers depend mostly on content size.
- MariaDB and older MySQL versions were not measured; plans can differ.
- The column model is a candidate schema written for this benchmark, not code in the plugin.

## Full results

Generated with `php bench/report.php bench/results/2026-12-12.jsonl`.

### Timings

#### 10,000 posts, 3 languages, no object cache

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 13.3 ms / 8q | 9.2 ms / 8q | 4.2 ms / 6q | 3.2× |
| front_listing_no_count | 8.6 ms / 7q | 8.6 ms / 7q | 3.4 ms / 5q | 2.5× |
| front_listing_default | 9.0 ms / 6q | 13.5 ms / 8q | 5.4 ms / 6q | 1.7× |
| front_listing_page50 | 13.3 ms / 8q | 8.3 ms / 8q | 3.9 ms / 6q | 3.4× |
| admin_list | 10.2 ms / 8q | 11.1 ms / 8q | 5.7 ms / 6q | 1.8× |
| category | 4.9 ms / 10q | 5.3 ms / 10q | 5.0 ms / 8q | 1.0× |
| category_meta | 6.0 ms / 10q | 6.7 ms / 10q | 5.0 ms / 8q | 1.2× |
| search | 46.8 ms / 8q | 46.4 ms / 8q | 13.5 ms / 6q | 3.5× |
| counts_by_language | 12.8 ms / 2q | 16.8 ms / 1q | 5.3 ms / 1q | 2.4× |
| translations_of_post | 5.2 ms / 9q | 2.1 ms / 9q | 1.0 ms / 3q | 5.2× |
| listing_with_switcher | 35.6 ms / 53q | 38.3 ms / 54q | 16.8 ms / 26q | 2.1× |
| insert_post_with_language | 20.4 ms / 43q | 19.1 ms / 43q | 11.0 ms / 34q | 1.9× |
| insert_post_with_language_no_term_count | 9.4 ms / 41q | 11.1 ms / 41q | – | – |
| create_translation | 20.1 ms / 65q | 19.8 ms / 60q | 4.7 ms / 17q | 4.3× |
| create_translation_no_term_count | 14.1 ms / 59q | 18.1 ms / 56q | – | – |
| create_translation_minimal | 15.5 ms / 38q | 18.8 ms / 38q | – | – |
| create_translation_minimal_no_term_count | 8.1 ms / 34q | 9.7 ms / 34q | – | – |

#### 10,000 posts, 3 languages, Redis (warm)

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 1.5 ms / 0q | 1.6 ms / 0q | 0.9 ms / 0q | 1.6× |
| front_listing_no_count | 1.3 ms / 0q | 1.5 ms / 0q | 1.0 ms / 0q | 1.2× |
| front_listing_default | 1.1 ms / 0q | 1.4 ms / 0q | 1.2 ms / 0q | 0.9× |
| front_listing_page50 | 1.5 ms / 0q | 1.2 ms / 0q | 1.2 ms / 0q | 1.2× |
| admin_list | 1.4 ms / 0q | 1.9 ms / 0q | 1.6 ms / 0q | 0.8× |
| category | 1.8 ms / 0q | 1.7 ms / 0q | 1.6 ms / 0q | 1.1× |
| category_meta | 1.4 ms / 0q | 1.4 ms / 0q | 1.6 ms / 0q | 0.9× |
| search | 1.5 ms / 0q | 1.5 ms / 0q | 1.1 ms / 0q | 1.3× |
| counts_by_language | 0.1 ms / 0q | 0.1 ms / 0q | 0.1 ms / 0q | 0.9× |
| translations_of_post | 1.1 ms / 0q | 1.3 ms / 0q | 0.5 ms / 0q | 2.2× |
| listing_with_switcher | 10.3 ms / 0q | 13.9 ms / 0q | 3.7 ms / 0q | 2.8× |
| insert_post_with_language | 21.2 ms / 42q | 22.6 ms / 42q | 16.3 ms / 33q | 1.3× |
| create_translation | 30.0 ms / 56q | 24.6 ms / 51q | 5.5 ms / 13q | 5.5× |
| create_translation_minimal | 19.7 ms / 29q | 19.4 ms / 29q | – | – |

#### 10,000 posts, 10 languages, no object cache

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 6.8 ms / 8q | 6.6 ms / 8q | 4.0 ms / 6q | 1.7× |
| front_listing_no_count | 6.6 ms / 7q | 6.0 ms / 7q | 3.4 ms / 5q | 1.9× |
| front_listing_default | 10.2 ms / 6q | 8.2 ms / 8q | 3.4 ms / 6q | 3.0× |
| front_listing_page50 | 5.9 ms / 8q | 7.4 ms / 8q | 3.4 ms / 6q | 1.7× |
| admin_list | 6.9 ms / 8q | 10.6 ms / 8q | 5.1 ms / 6q | 1.3× |
| category | 4.8 ms / 10q | 5.7 ms / 10q | 4.8 ms / 8q | 1.0× |
| category_meta | 6.0 ms / 10q | 3.8 ms / 10q | 4.4 ms / 8q | 1.3× |
| search | 9.1 ms / 8q | 11.7 ms / 8q | 7.1 ms / 6q | 1.3× |
| counts_by_language | 18.7 ms / 2q | 19.5 ms / 1q | 5.5 ms / 1q | 3.4× |
| translations_of_post | 3.4 ms / 13q | 4.6 ms / 13q | 1.6 ms / 3q | 2.1× |
| listing_with_switcher | 32.7 ms / 92q | 36.1 ms / 92q | 18.7 ms / 26q | 1.8× |
| insert_post_with_language | 13.4 ms / 43q | 14.4 ms / 43q | 11.6 ms / 34q | 1.2× |
| insert_post_with_language_no_term_count | 12.7 ms / 41q | 11.3 ms / 41q | – | – |
| create_translation | 27.0 ms / 89q | 26.3 ms / 84q | 4.6 ms / 17q | 5.8× |
| create_translation_no_term_count | 25.0 ms / 83q | 24.4 ms / 80q | – | – |
| create_translation_minimal | 14.1 ms / 41q | 14.1 ms / 41q | – | – |
| create_translation_minimal_no_term_count | 7.1 ms / 37q | 9.1 ms / 37q | – | – |

#### 10,000 posts, 10 languages, Redis (warm)

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 1.5 ms / 0q | 2.1 ms / 0q | 1.0 ms / 0q | 1.5× |
| front_listing_no_count | 1.4 ms / 0q | 1.4 ms / 0q | 1.2 ms / 0q | 1.2× |
| front_listing_default | 1.3 ms / 0q | 1.4 ms / 0q | 0.9 ms / 0q | 1.4× |
| front_listing_page50 | 1.3 ms / 0q | 1.3 ms / 0q | 1.0 ms / 0q | 1.3× |
| admin_list | 1.9 ms / 0q | 1.4 ms / 0q | 1.1 ms / 0q | 1.7× |
| category | 1.7 ms / 0q | 1.3 ms / 0q | 1.3 ms / 0q | 1.3× |
| category_meta | 1.4 ms / 0q | 1.5 ms / 0q | 1.2 ms / 0q | 1.2× |
| search | 1.4 ms / 0q | 1.5 ms / 0q | 1.3 ms / 0q | 1.1× |
| counts_by_language | 0.1 ms / 0q | 0.2 ms / 0q | 0.1 ms / 0q | 1.0× |
| translations_of_post | 1.6 ms / 0q | 1.8 ms / 0q | 0.5 ms / 0q | 3.3× |
| listing_with_switcher | 13.4 ms / 0q | 13.7 ms / 0q | 4.2 ms / 0q | 3.2× |
| insert_post_with_language | 20.3 ms / 42q | 18.7 ms / 42q | 15.7 ms / 33q | 1.3× |
| create_translation | 40.0 ms / 77q | 31.0 ms / 72q | 5.8 ms / 13q | 6.9× |
| create_translation_minimal | 15.4 ms / 29q | 14.8 ms / 29q | – | – |

#### 100,000 posts, 3 languages, no object cache

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 60.5 ms / 8q | 63.4 ms / 8q | 11.0 ms / 6q | 5.5× |
| front_listing_no_count | 59.2 ms / 7q | 62.8 ms / 7q | 2.7 ms / 5q | 22.3× |
| front_listing_default | 77.2 ms / 6q | 105.7 ms / 8q | 18.6 ms / 6q | 4.2× |
| front_listing_page50 | 63.4 ms / 8q | 63.3 ms / 8q | 10.0 ms / 6q | 6.4× |
| admin_list | 67.5 ms / 8q | 66.3 ms / 8q | 24.2 ms / 6q | 2.8× |
| category | 13.8 ms / 10q | 15.0 ms / 10q | 12.4 ms / 8q | 1.1× |
| category_meta | 18.9 ms / 10q | 17.3 ms / 10q | 20.2 ms / 8q | 0.9× |
| search | 433.7 ms / 8q | 436.7 ms / 8q | 101.6 ms / 6q | 4.3× |
| counts_by_language | 128.2 ms / 2q | 207.3 ms / 1q | 50.0 ms / 1q | 2.6× |
| translations_of_post | 3.7 ms / 9q | 2.2 ms / 9q | 0.9 ms / 3q | 4.1× |
| listing_with_switcher | 87.3 ms / 54q | 89.8 ms / 54q | 22.9 ms / 26q | 3.8× |
| insert_post_with_language | 60.1 ms / 43q | 66.6 ms / 43q | 13.6 ms / 34q | 4.4× |
| insert_post_with_language_no_term_count | 14.5 ms / 41q | 11.9 ms / 41q | – | – |
| create_translation | 67.1 ms / 65q | 78.2 ms / 60q | 5.4 ms / 17q | 12.4× |
| create_translation_no_term_count | 19.9 ms / 59q | 22.8 ms / 56q | – | – |
| create_translation_minimal | 53.9 ms / 38q | 59.2 ms / 38q | – | – |
| create_translation_minimal_no_term_count | 8.8 ms / 34q | 12.9 ms / 34q | – | – |

#### 100,000 posts, 3 languages, Redis (warm)

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 1.2 ms / 0q | 1.4 ms / 0q | 1.0 ms / 0q | 1.2× |
| front_listing_no_count | 1.4 ms / 0q | 1.4 ms / 0q | 1.2 ms / 0q | 1.2× |
| front_listing_default | 1.1 ms / 0q | 1.5 ms / 0q | 1.2 ms / 0q | 0.9× |
| front_listing_page50 | 1.8 ms / 0q | 1.5 ms / 0q | 1.0 ms / 0q | 1.8× |
| admin_list | 1.5 ms / 0q | 1.5 ms / 0q | 1.2 ms / 0q | 1.2× |
| category | 1.4 ms / 0q | 1.6 ms / 0q | 1.3 ms / 0q | 1.1× |
| category_meta | 1.7 ms / 0q | 1.9 ms / 0q | 1.6 ms / 0q | 1.1× |
| search | 1.3 ms / 0q | 1.3 ms / 0q | 1.2 ms / 0q | 1.0× |
| counts_by_language | 0.1 ms / 0q | 0.1 ms / 0q | 0.1 ms / 0q | 1.0× |
| translations_of_post | 1.1 ms / 0q | 1.1 ms / 0q | 0.6 ms / 0q | 1.7× |
| listing_with_switcher | 8.8 ms / 0q | 11.1 ms / 0q | 5.1 ms / 0q | 1.7× |
| insert_post_with_language | 63.0 ms / 41q | 62.6 ms / 41q | 16.7 ms / 33q | 3.8× |
| create_translation | 71.3 ms / 56q | 76.0 ms / 51q | 6.4 ms / 13q | 11.2× |
| create_translation_minimal | 53.8 ms / 29q | 61.4 ms / 29q | – | – |

#### 100,000 posts, 10 languages, no object cache

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 33.9 ms / 8q | 29.6 ms / 8q | 10.6 ms / 6q | 3.2× |
| front_listing_no_count | 28.6 ms / 7q | 29.3 ms / 7q | 3.1 ms / 5q | 9.2× |
| front_listing_default | 111.0 ms / 6q | 50.2 ms / 8q | 12.0 ms / 6q | 9.3× |
| front_listing_page50 | 31.7 ms / 8q | 30.0 ms / 8q | 7.3 ms / 6q | 4.4× |
| admin_list | 31.5 ms / 8q | 29.7 ms / 8q | 11.9 ms / 6q | 2.7× |
| category | 11.9 ms / 10q | 11.4 ms / 10q | 13.3 ms / 8q | 0.9× |
| category_meta | 13.9 ms / 10q | 15.7 ms / 10q | 14.9 ms / 8q | 0.9× |
| search | 62.8 ms / 8q | 56.8 ms / 8q | 44.7 ms / 6q | 1.4× |
| counts_by_language | 248.0 ms / 2q | 243.3 ms / 1q | 48.7 ms / 1q | 5.1× |
| translations_of_post | 3.7 ms / 13q | 4.8 ms / 13q | 1.7 ms / 3q | 2.2× |
| listing_with_switcher | 62.7 ms / 94q | 61.4 ms / 94q | 19.2 ms / 26q | 3.3× |
| insert_post_with_language | 38.3 ms / 43q | 35.2 ms / 43q | 10.8 ms / 34q | 3.6× |
| insert_post_with_language_no_term_count | 11.9 ms / 41q | 11.5 ms / 41q | – | – |
| create_translation | 50.5 ms / 89q | 52.4 ms / 84q | 7.5 ms / 17q | 6.7× |
| create_translation_no_term_count | 17.4 ms / 83q | 29.4 ms / 80q | – | – |
| create_translation_minimal | 33.5 ms / 41q | 38.7 ms / 41q | – | – |
| create_translation_minimal_no_term_count | 12.2 ms / 37q | 12.1 ms / 37q | – | – |

#### 100,000 posts, 10 languages, Redis (warm)

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 1.3 ms / 0q | 1.5 ms / 0q | 1.1 ms / 0q | 1.2× |
| front_listing_no_count | 1.3 ms / 0q | 1.2 ms / 0q | 1.0 ms / 0q | 1.3× |
| front_listing_default | 1.2 ms / 0q | 1.3 ms / 0q | 1.6 ms / 0q | 0.7× |
| front_listing_page50 | 1.4 ms / 0q | 2.1 ms / 0q | 1.2 ms / 0q | 1.2× |
| admin_list | 1.5 ms / 0q | 1.9 ms / 0q | 1.2 ms / 0q | 1.2× |
| category | 1.3 ms / 0q | 1.5 ms / 0q | 1.5 ms / 0q | 0.9× |
| category_meta | 1.5 ms / 0q | 2.2 ms / 0q | 1.6 ms / 0q | 1.0× |
| search | 1.5 ms / 0q | 1.5 ms / 0q | 1.5 ms / 0q | 1.0× |
| counts_by_language | 0.2 ms / 0q | 0.2 ms / 0q | 0.2 ms / 0q | 1.0× |
| translations_of_post | 1.8 ms / 0q | 2.0 ms / 0q | 0.4 ms / 0q | 4.1× |
| listing_with_switcher | 12.0 ms / 0q | 13.4 ms / 0q | 5.8 ms / 0q | 2.1× |
| insert_post_with_language | 43.4 ms / 42q | 44.8 ms / 42q | 18.6 ms / 33q | 2.3× |
| create_translation | 56.8 ms / 77q | 59.0 ms / 72q | 5.9 ms / 13q | 9.7× |
| create_translation_minimal | 37.1 ms / 29q | 35.5 ms / 29q | – | – |

#### 500,000 posts, 3 languages, no object cache

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 344.2 ms / 8q | 329.2 ms / 8q | 35.2 ms / 6q | 9.8× |
| front_listing_no_count | 512.7 ms / 7q | 303.7 ms / 7q | 3.2 ms / 5q | 161.2× |
| front_listing_default | 646.6 ms / 6q | 549.4 ms / 8q | 69.5 ms / 6q | 9.3× |
| front_listing_page50 | 345.6 ms / 8q | 320.5 ms / 8q | 39.6 ms / 6q | 8.7× |
| admin_list | 354.9 ms / 8q | 333.9 ms / 8q | 115.4 ms / 6q | 3.1× |
| category | 48.3 ms / 10q | 55.4 ms / 10q | 52.2 ms / 8q | 0.9× |
| category_meta | 73.4 ms / 10q | 63.5 ms / 10q | 78.2 ms / 8q | 0.9× |
| search | 2,244.6 ms / 8q | 2,322.0 ms / 8q | 537.7 ms / 6q | 4.2× |
| counts_by_language | 646.5 ms / 2q | 1,073.2 ms / 1q | 257.1 ms / 1q | 2.5× |
| translations_of_post | 4.9 ms / 9q | 4.2 ms / 9q | 2.1 ms / 3q | 2.4× |
| listing_with_switcher | 360.5 ms / 54q | 365.2 ms / 55q | 49.7 ms / 26q | 7.3× |
| insert_post_with_language | 263.0 ms / 43q | 257.3 ms / 43q | 8.5 ms / 34q | 30.9× |
| insert_post_with_language_no_term_count | 9.6 ms / 41q | 11.2 ms / 41q | – | – |
| create_translation | 269.9 ms / 61q | 271.7 ms / 57q | 5.1 ms / 17q | 53.0× |
| create_translation_no_term_count | 18.4 ms / 53q | 14.2 ms / 51q | – | – |
| create_translation_minimal | 257.0 ms / 49q | 262.7 ms / 50q | – | – |
| create_translation_minimal_no_term_count | 10.9 ms / 43q | 7.7 ms / 44q | – | – |

#### 500,000 posts, 3 languages, Redis (warm)

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 1.3 ms / 0q | 1.2 ms / 0q | 1.0 ms / 0q | 1.2× |
| front_listing_no_count | 1.4 ms / 0q | 1.3 ms / 0q | 1.0 ms / 0q | 1.3× |
| front_listing_default | 1.4 ms / 0q | 1.2 ms / 0q | 1.1 ms / 0q | 1.2× |
| front_listing_page50 | 1.2 ms / 0q | 1.5 ms / 0q | 0.8 ms / 0q | 1.5× |
| admin_list | 1.9 ms / 0q | 1.7 ms / 0q | 1.3 ms / 0q | 1.4× |
| category | 1.6 ms / 0q | 1.9 ms / 0q | 1.4 ms / 0q | 1.2× |
| category_meta | 1.8 ms / 0q | 1.5 ms / 0q | 1.6 ms / 0q | 1.1× |
| search | 1.4 ms / 0q | 1.7 ms / 0q | 0.9 ms / 0q | 1.6× |
| counts_by_language | 0.1 ms / 0q | 0.1 ms / 0q | 0.1 ms / 0q | 1.0× |
| translations_of_post | 1.2 ms / 0q | 1.1 ms / 0q | 0.4 ms / 0q | 3.2× |
| listing_with_switcher | 10.8 ms / 0q | 8.4 ms / 0q | 3.5 ms / 0q | 3.1× |
| insert_post_with_language | 270.4 ms / 42q | 282.3 ms / 42q | 18.4 ms / 33q | 14.7× |
| create_translation | 269.8 ms / 57q | 282.5 ms / 52q | 6.8 ms / 15q | 40.0× |
| create_translation_minimal | 247.1 ms / 45q | 263.6 ms / 45q | – | – |

#### 500,000 posts, 10 languages, no object cache

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 133.9 ms / 8q | 138.2 ms / 8q | 16.8 ms / 6q | 8.0× |
| front_listing_no_count | 135.8 ms / 7q | 135.5 ms / 7q | 2.8 ms / 5q | 49.4× |
| front_listing_default | 937.7 ms / 6q | 241.2 ms / 8q | 28.7 ms / 6q | 32.7× |
| front_listing_page50 | 136.0 ms / 8q | 140.4 ms / 8q | 16.1 ms / 6q | 8.4× |
| admin_list | 136.0 ms / 8q | 152.7 ms / 8q | 40.3 ms / 6q | 3.4× |
| category | 34.4 ms / 10q | 35.4 ms / 10q | 38.3 ms / 8q | 0.9× |
| category_meta | 95.1 ms / 10q | 104.9 ms / 10q | 51.0 ms / 8q | 1.9× |
| search | 297.6 ms / 8q | 276.0 ms / 8q | 196.4 ms / 6q | 1.5× |
| counts_by_language | 1,220.3 ms / 2q | 1,326.9 ms / 1q | 260.4 ms / 1q | 4.7× |
| translations_of_post | 6.5 ms / 14q | 3.9 ms / 14q | 1.5 ms / 3q | 4.4× |
| listing_with_switcher | 179.5 ms / 99q | 191.5 ms / 99q | 29.9 ms / 26q | 6.0× |
| insert_post_with_language | 122.0 ms / 43q | 127.3 ms / 43q | 10.3 ms / 34q | 11.8× |
| insert_post_with_language_no_term_count | 11.0 ms / 41q | 11.9 ms / 41q | – | – |
| create_translation | 155.7 ms / 89q | 143.9 ms / 84q | 4.8 ms / 17q | 32.6× |
| create_translation_no_term_count | 21.0 ms / 83q | 26.9 ms / 80q | – | – |
| create_translation_minimal | 136.3 ms / 41q | 123.8 ms / 41q | – | – |
| create_translation_minimal_no_term_count | 7.2 ms / 37q | 10.7 ms / 37q | – | – |

#### 500,000 posts, 10 languages, Redis (warm)

| Case | tax (v0.1) | taxall | col | col vs tax |
|---|---:|---:|---:|---:|
| front_listing | 1.5 ms / 0q | 1.3 ms / 0q | 1.2 ms / 0q | 1.3× |
| front_listing_no_count | 1.3 ms / 0q | 1.3 ms / 0q | 0.9 ms / 0q | 1.4× |
| front_listing_default | 1.0 ms / 0q | 1.2 ms / 0q | 1.1 ms / 0q | 1.0× |
| front_listing_page50 | 1.2 ms / 0q | 1.4 ms / 0q | 1.1 ms / 0q | 1.2× |
| admin_list | 1.3 ms / 0q | 1.6 ms / 0q | 1.8 ms / 0q | 0.7× |
| category | 1.5 ms / 0q | 1.6 ms / 0q | 1.6 ms / 0q | 0.9× |
| category_meta | 1.5 ms / 0q | 1.5 ms / 0q | 1.5 ms / 0q | 1.0× |
| search | 1.5 ms / 0q | 1.3 ms / 0q | 1.2 ms / 0q | 1.2× |
| counts_by_language | 0.1 ms / 0q | 0.3 ms / 0q | 0.1 ms / 0q | 1.0× |
| translations_of_post | 2.0 ms / 0q | 2.2 ms / 0q | 0.5 ms / 0q | 4.0× |
| listing_with_switcher | 13.9 ms / 0q | 15.0 ms / 0q | 5.2 ms / 0q | 2.7× |
| insert_post_with_language | 118.9 ms / 42q | 142.4 ms / 42q | 17.7 ms / 33q | 6.7× |
| create_translation | 145.5 ms / 77q | 150.6 ms / 72q | 7.1 ms / 13q | 20.6× |
| create_translation_minimal | 129.8 ms / 29q | 126.9 ms / 29q | – | – |

### EXPLAIN of the main query (no object cache)

#### 10,000 posts, 10 languages

| Case | Model | Main query | Plan |
|---|---|---:|---|
| front_listing | tax | 2.49 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | taxall | 2.52 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | col | 0.7 ms | posts(ref type_status_locale_date, 704 rows, index) |
| front_listing_no_count | tax | 2.43 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | taxall | 2.4 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | col | 0.42 ms | posts(ref type_status_locale_date, 704 rows, index) |
| front_listing_default | tax | 6.96 ms | posts(ref type_status_date, 4778 rows, filesort+temporary+index) > <subquery2>(eq_ref <auto_distinct_key>, 1 rows, where) > term_taxonomy(ref taxonomy, 10 rows, index) > term_relationships(ref term_taxonomy_id, 15 rows, index) |
| front_listing_default | taxall | 3.88 ms | term_relationships(ref term_taxonomy_id, 1815 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_default | col | 0.98 ms | posts(ref type_status_locale_date, 1385 rows, index) |
| front_listing_page50 | tax | 2.06 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | taxall | 2.43 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | col | 0.66 ms | posts(ref type_status_locale_date, 704 rows, index) |
| admin_list | tax | 2.31 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | taxall | 2.82 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | col | 1.19 ms | posts(range type_status_locale_date, 794 rows, filesort+where+index) |
| category | tax | 0.89 ms | tt1(ref term_taxonomy_id, 362 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | taxall | 1.06 ms | tt1(ref term_taxonomy_id, 362 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | col | 0.97 ms | term_relationships(ref term_taxonomy_id, 362 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | tax | 1.23 ms | tt1(ref term_taxonomy_id, 362 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | taxall | 1.18 ms | tt1(ref term_taxonomy_id, 362 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 3 rows, where) |
| category_meta | col | 1.35 ms | term_relationships(ref term_taxonomy_id, 362 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 3 rows, where) |
| search | tax | 5.42 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| search | taxall | 6.29 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| search | col | 4.07 ms | posts(ref type_status_locale_date, 704 rows, where) |
| counts_by_language | tax | 16.1 ms | tt(ref taxonomy, 10 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 15 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | taxall | 19.41 ms | tt(ref taxonomy, 10 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 14 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | col | 5.4 ms | posts(ref type_status_locale_date, 4750 rows, temporary+index) |
| translations_of_post | tax | 0.3 ms | term_relationships(ref term_taxonomy_id, 7 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | taxall | 0.38 ms | term_relationships(ref term_taxonomy_id, 7 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | col | 0.48 ms | posts(ref post_translation_group, 7 rows, where) |
| listing_with_switcher | tax | 2.63 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | taxall | 2.55 ms | term_relationships(ref term_taxonomy_id, 925 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | col | 0.67 ms | posts(ref type_status_locale_date, 704 rows, index) |

#### 10,000 posts, 3 languages

| Case | Model | Main query | Plan |
|---|---|---:|---|
| front_listing | tax | 9.2 ms | posts(ref type_status_date, 4773 rows, filesort+temporary+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| front_listing | taxall | 5.03 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | col | 1.16 ms | posts(ref type_status_locale_date, 1928 rows, index) |
| front_listing_no_count | tax | 4.74 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | taxall | 4.5 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | col | 0.44 ms | posts(ref type_status_locale_date, 1928 rows, index) |
| front_listing_default | tax | 6.17 ms | posts(ref type_status_date, 4773 rows, filesort+temporary+index) > <subquery2>(eq_ref <auto_distinct_key>, 1 rows, where) > term_taxonomy(ref taxonomy, 3 rows, index) > term_relationships(ref term_taxonomy_id, 7 rows, index) |
| front_listing_default | taxall | 8.66 ms | term_relationships(ref term_taxonomy_id, 5010 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_default | col | 2.02 ms | posts(ref type_status_locale_date, 3811 rows, index) |
| front_listing_page50 | tax | 9.04 ms | posts(ref type_status_date, 4773 rows, filesort+temporary+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| front_listing_page50 | taxall | 4.66 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | col | 1.15 ms | posts(ref type_status_locale_date, 1928 rows, index) |
| admin_list | tax | 5.4 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | taxall | 5.07 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | col | 2.27 ms | posts(range type_status_locale_date, 2133 rows, filesort+where+index) |
| category | tax | 1.03 ms | tt1(ref term_taxonomy_id, 383 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | taxall | 1.14 ms | tt1(ref term_taxonomy_id, 383 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | col | 1.26 ms | term_relationships(ref term_taxonomy_id, 383 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | tax | 1.61 ms | tt1(ref term_taxonomy_id, 383 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | taxall | 1.76 ms | tt1(ref term_taxonomy_id, 383 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 3 rows, where) |
| category_meta | col | 1.67 ms | term_relationships(ref term_taxonomy_id, 383 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| search | tax | 41.72 ms | posts(ref type_status_date, 4773 rows, filesort+temporary+where) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| search | taxall | 41.28 ms | posts(ref type_status_date, 4740 rows, filesort+temporary+where) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| search | col | 10.26 ms | posts(ref type_status_locale_date, 1928 rows, where) |
| counts_by_language | tax | 10.13 ms | tt(ref taxonomy, 3 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 7 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | taxall | 16.63 ms | tt(ref taxonomy, 3 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 8 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | col | 5.23 ms | posts(ref type_status_locale_date, 4759 rows, temporary+index) |
| translations_of_post | tax | 0.45 ms | term_relationships(ref term_taxonomy_id, 3 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | taxall | 0.26 ms | term_relationships(ref term_taxonomy_id, 3 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | col | 0.36 ms | posts(ref post_translation_group, 3 rows, where) |
| listing_with_switcher | tax | 5.56 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | taxall | 5.57 ms | term_relationships(ref term_taxonomy_id, 2509 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | col | 1.11 ms | posts(ref type_status_locale_date, 1928 rows, index) |

#### 100,000 posts, 10 languages

| Case | Model | Main query | Plan |
|---|---|---:|---|
| front_listing | tax | 28.11 ms | term_relationships(ref term_taxonomy_id, 16292 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | taxall | 24.75 ms | term_relationships(ref term_taxonomy_id, 15690 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | col | 4 ms | posts(ref type_status_locale_date, 11974 rows, index) |
| front_listing_no_count | tax | 23.64 ms | term_relationships(ref term_taxonomy_id, 16292 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | taxall | 24.52 ms | term_relationships(ref term_taxonomy_id, 15690 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | col | 0.42 ms | posts(ref type_status_locale_date, 11974 rows, index) |
| front_listing_default | tax | 106.34 ms | posts(ref type_status_date, 47539 rows, filesort+temporary+index) > <subquery2>(eq_ref <auto_distinct_key>, 1 rows, where) > term_taxonomy(ref taxonomy, 10 rows, index) > term_relationships(ref term_taxonomy_id, 16 rows, index) |
| front_listing_default | taxall | 45.44 ms | term_relationships(ref term_taxonomy_id, 32952 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_default | col | 6.63 ms | posts(ref type_status_locale_date, 23976 rows, index) |
| front_listing_page50 | tax | 25.98 ms | term_relationships(ref term_taxonomy_id, 16292 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | taxall | 25.29 ms | term_relationships(ref term_taxonomy_id, 15690 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | col | 3.75 ms | posts(ref type_status_locale_date, 11974 rows, index) |
| admin_list | tax | 25.96 ms | term_relationships(ref term_taxonomy_id, 16292 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | taxall | 24.24 ms | term_relationships(ref term_taxonomy_id, 15690 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | col | 7.62 ms | posts(range type_status_locale_date, 12750 rows, filesort+where+index) |
| category | tax | 7.08 ms | tt1(ref term_taxonomy_id, 3894 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | taxall | 6.32 ms | tt1(ref term_taxonomy_id, 3894 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | col | 8.25 ms | term_relationships(ref term_taxonomy_id, 3894 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | tax | 9.01 ms | tt1(ref term_taxonomy_id, 3894 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | taxall | 9.11 ms | tt1(ref term_taxonomy_id, 3894 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | col | 10.13 ms | term_relationships(ref term_taxonomy_id, 3894 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| search | tax | 57.38 ms | term_relationships(ref term_taxonomy_id, 16292 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| search | taxall | 51.6 ms | term_relationships(ref term_taxonomy_id, 15690 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| search | col | 41.1 ms | posts(ref type_status_locale_date, 11974 rows, where) |
| counts_by_language | tax | 228.21 ms | tt(ref taxonomy, 10 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 16 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | taxall | 243.12 ms | tt(ref taxonomy, 10 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 17 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | col | 48.57 ms | posts(ref type_status_locale_date, 47607 rows, temporary+index) |
| translations_of_post | tax | 0.41 ms | term_relationships(ref term_taxonomy_id, 7 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | taxall | 0.37 ms | term_relationships(ref term_taxonomy_id, 7 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | col | 0.49 ms | posts(ref post_translation_group, 7 rows, where) |
| listing_with_switcher | tax | 24.67 ms | term_relationships(ref term_taxonomy_id, 16292 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | taxall | 21.52 ms | term_relationships(ref term_taxonomy_id, 15690 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | col | 3.04 ms | posts(ref type_status_locale_date, 11974 rows, index) |

#### 100,000 posts, 3 languages

| Case | Model | Main query | Plan |
|---|---|---:|---|
| front_listing | tax | 55.82 ms | term_relationships(ref term_taxonomy_id, 42384 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | taxall | 58.47 ms | term_relationships(ref term_taxonomy_id, 46114 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | col | 8.12 ms | posts(ref type_status_locale_date, 36008 rows, index) |
| front_listing_no_count | tax | 53.88 ms | term_relationships(ref term_taxonomy_id, 42384 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | taxall | 56.49 ms | term_relationships(ref term_taxonomy_id, 46114 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | col | 0.34 ms | posts(ref type_status_locale_date, 36008 rows, index) |
| front_listing_default | tax | 73.13 ms | posts(ref type_status_date, 47675 rows, filesort+temporary+index) > <subquery2>(eq_ref <auto_distinct_key>, 1 rows, where) > term_taxonomy(ref taxonomy, 3 rows, index) > term_relationships(ref term_taxonomy_id, 6 rows, index) |
| front_listing_default | taxall | 97.96 ms | term_relationships(ref term_taxonomy_id, 82744 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_default | col | 14.68 ms | posts(ref type_status_locale_date, 47232 rows, index) |
| front_listing_page50 | tax | 58.39 ms | term_relationships(ref term_taxonomy_id, 42384 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | taxall | 58.07 ms | term_relationships(ref term_taxonomy_id, 46114 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | col | 6.95 ms | posts(ref type_status_locale_date, 36008 rows, index) |
| admin_list | tax | 60.34 ms | term_relationships(ref term_taxonomy_id, 42384 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | taxall | 59.72 ms | term_relationships(ref term_taxonomy_id, 46114 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | col | 20.2 ms | posts(range type_status_locale_date, 38127 rows, filesort+where+index) |
| category | tax | 8.24 ms | tt1(ref term_taxonomy_id, 3657 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | taxall | 9.09 ms | tt1(ref term_taxonomy_id, 3657 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | col | 8.61 ms | term_relationships(ref term_taxonomy_id, 3657 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | tax | 13.24 ms | tt1(ref term_taxonomy_id, 3657 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | taxall | 12.8 ms | tt1(ref term_taxonomy_id, 3657 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | col | 15.94 ms | term_relationships(ref term_taxonomy_id, 3657 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| search | tax | 428.37 ms | posts(ref type_status_date, 47675 rows, filesort+temporary+where) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| search | taxall | 431.92 ms | posts(ref type_status_date, 47170 rows, filesort+temporary+where) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| search | col | 98.07 ms | posts(ref type_status_locale_date, 36008 rows, where) |
| counts_by_language | tax | 107.97 ms | tt(ref taxonomy, 3 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 6 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | taxall | 207.19 ms | tt(ref taxonomy, 3 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 8 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | col | 49.85 ms | posts(ref type_status_locale_date, 47232 rows, temporary+index) |
| translations_of_post | tax | 0.47 ms | term_relationships(ref term_taxonomy_id, 3 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | taxall | 0.27 ms | term_relationships(ref term_taxonomy_id, 3 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | col | 0.32 ms | posts(ref post_translation_group, 3 rows, where) |
| listing_with_switcher | tax | 56.44 ms | term_relationships(ref term_taxonomy_id, 42384 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | taxall | 58.04 ms | term_relationships(ref term_taxonomy_id, 46114 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | col | 7.2 ms | posts(ref type_status_locale_date, 36008 rows, index) |

#### 500,000 posts, 10 languages

| Case | Model | Main query | Plan |
|---|---|---:|---|
| front_listing | tax | 128.9 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | taxall | 132.97 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | col | 13.54 ms | posts(ref type_status_locale_date, 63180 rows, index) |
| front_listing_no_count | tax | 130.56 ms | term_relationships(ref term_taxonomy_id, 85188 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | taxall | 130.36 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | col | 0.37 ms | posts(ref type_status_locale_date, 63180 rows, index) |
| front_listing_default | tax | 934.14 ms | posts(ref type_status_date, 232501 rows, filesort+temporary+index) > <subquery2>(eq_ref <auto_distinct_key>, 1 rows, where) > term_taxonomy(ref taxonomy, 10 rows, index) > term_relationships(ref term_taxonomy_id, 15 rows, index) |
| front_listing_default | taxall | 236.44 ms | term_relationships(ref term_taxonomy_id, 156790 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_default | col | 24.83 ms | posts(ref type_status_locale_date, 120974 rows, index) |
| front_listing_page50 | tax | 130.81 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | taxall | 133.44 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | col | 12.98 ms | posts(ref type_status_locale_date, 63180 rows, index) |
| admin_list | tax | 130.03 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | taxall | 145.67 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | col | 35.58 ms | posts(range type_status_locale_date, 66998 rows, filesort+where+index) |
| category | tax | 27.97 ms | tt1(ref term_taxonomy_id, 30540 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | taxall | 29.8 ms | tt1(ref term_taxonomy_id, 32936 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | col | 33.05 ms | term_relationships(ref term_taxonomy_id, 32936 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | tax | 89.78 ms | tt1(ref term_taxonomy_id, 30540 rows, filesort+temporary+where+index) > postmeta(ref post_id, 2 rows, where) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | taxall | 98.33 ms | tt1(ref term_taxonomy_id, 32936 rows, filesort+temporary+where+index) > postmeta(ref post_id, 2 rows, where) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | col | 45.97 ms | term_relationships(ref term_taxonomy_id, 32936 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| search | tax | 292.35 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| search | taxall | 269.22 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| search | col | 192.3 ms | posts(ref type_status_locale_date, 63180 rows, where) |
| counts_by_language | tax | 1104.68 ms | tt(ref taxonomy, 10 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 15 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | taxall | 1326.74 ms | tt(ref taxonomy, 10 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 16 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | col | 260.19 ms | posts(ref type_status_locale_date, 231947 rows, temporary+index) |
| translations_of_post | tax | 0.66 ms | term_relationships(ref term_taxonomy_id, 8 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | taxall | 0.47 ms | term_relationships(ref term_taxonomy_id, 8 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | col | 0.47 ms | posts(ref post_translation_group, 8 rows, where) |
| listing_with_switcher | tax | 137.02 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | taxall | 131.5 ms | term_relationships(ref term_taxonomy_id, 77408 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | col | 13.02 ms | posts(ref type_status_locale_date, 63180 rows, index) |

#### 500,000 posts, 3 languages

| Case | Model | Main query | Plan |
|---|---|---:|---|
| front_listing | tax | 338.94 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | taxall | 325.11 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing | col | 31.96 ms | posts(ref type_status_locale_date, 186434 rows, index) |
| front_listing_no_count | tax | 507.41 ms | posts(ref type_status_date, 231271 rows, filesort+temporary+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| front_listing_no_count | taxall | 296.82 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_no_count | col | 0.4 ms | posts(ref type_status_locale_date, 186434 rows, index) |
| front_listing_default | tax | 642.68 ms | posts(ref type_status_date, 231221 rows, filesort+temporary+index) > <subquery2>(eq_ref <auto_distinct_key>, 1 rows, where) > term_taxonomy(ref taxonomy, 3 rows, index) > term_relationships(ref term_taxonomy_id, 6 rows, index) |
| front_listing_default | taxall | 542.63 ms | term_relationships(ref term_taxonomy_id, 433790 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_default | col | 65.34 ms | posts(ref type_status_locale_date, 230668 rows, index) |
| front_listing_page50 | tax | 340.44 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | taxall | 315.57 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| front_listing_page50 | col | 35.38 ms | posts(ref type_status_locale_date, 186434 rows, index) |
| admin_list | tax | 348.52 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | taxall | 328.42 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| admin_list | col | 110.08 ms | posts(range type_status_locale_date, 204438 rows, filesort+where+index) |
| category | tax | 42.81 ms | tt1(ref term_taxonomy_id, 31968 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | taxall | 48.49 ms | tt1(ref term_taxonomy_id, 31968 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category | col | 44.32 ms | term_relationships(ref term_taxonomy_id, 31968 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| category_meta | tax | 67.32 ms | tt1(ref term_taxonomy_id, 31968 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | taxall | 58.1 ms | tt1(ref term_taxonomy_id, 31968 rows, filesort+temporary+where+index) > term_relationships(eq_ref PRIMARY, 1 rows, index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| category_meta | col | 73.04 ms | term_relationships(ref term_taxonomy_id, 31968 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) > postmeta(ref post_id, 2 rows, where) |
| search | tax | 2239.7 ms | posts(ref type_status_date, 231221 rows, filesort+temporary+where) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| search | taxall | 2317.71 ms | posts(ref type_status_date, 231221 rows, filesort+temporary+where) > term_relationships(eq_ref PRIMARY, 1 rows, index) |
| search | col | 533.4 ms | posts(ref type_status_locale_date, 186434 rows, where) |
| counts_by_language | tax | 558 ms | tt(ref taxonomy, 3 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 6 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | taxall | 1073 ms | tt(ref taxonomy, 3 rows, temporary) > t(eq_ref PRIMARY, 1 rows) > tr(ref term_taxonomy_id, 7 rows, index) > p(eq_ref PRIMARY, 1 rows, where) |
| counts_by_language | col | 256.98 ms | posts(ref type_status_locale_date, 230668 rows, temporary+index) |
| translations_of_post | tax | 0.54 ms | term_relationships(ref term_taxonomy_id, 3 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | taxall | 0.49 ms | term_relationships(ref term_taxonomy_id, 3 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| translations_of_post | col | 0.57 ms | posts(ref post_translation_group, 3 rows, where) |
| listing_with_switcher | tax | 318.83 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | taxall | 330.65 ms | term_relationships(ref term_taxonomy_id, 222040 rows, filesort+temporary+where+index) > posts(eq_ref PRIMARY, 1 rows, where) |
| listing_with_switcher | col | 32.83 ms | posts(ref type_status_locale_date, 186434 rows, index) |
