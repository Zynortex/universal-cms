# Big sites

What the CMS does on a site with 125,000 records, measured on the three databases it supports, before and after the work of December 2026. The numbers can be repeated with one command, see [Measure it yourself](#measure-it-yourself).

## In short

- Every address of the table below answers in 0.4 s or faster and takes up to 12 MB of memory. Before, some of them took 13 s on MySQL, and `sitemap.xml` stopped the site with "out of memory".
- The slowest things left are sorting tens of thousands of entries by your own field and searching for a word that is on almost every page: 0.2–0.4 s.
- MariaDB 10.6 is as fast as MySQL 8.4. SQLite is as fast as both for reading.
- Small sites work as before. The word index appears by itself when one kind of records passes 2,000.

## The site and the conditions

| | |
|---|---|
| Entries of own content types | 100,000: 60,000 flats with 8 fields, 30,000 events with a date, 10,000 services |
| Blog | 20,000 posts of 2–6 KB, categories |
| Pages | 5,000 |
| Languages | 2, a part of the records is translated |
| PHP | 8.4, `memory_limit=128M`, the built-in server, one request at a time |
| Databases | SQLite 3.46, MySQL 8.4 and MariaDB 10.6 with their default 128 MB of memory for data |
| Page cache | off: with it a guest gets a ready file, and the database is not asked at all |

All of it ran in Docker on one ordinary computer with an SSD. Each address was opened several times, the table shows the median. A shared hosting is usually slower, so compare the columns with each other and do not expect the same milliseconds. Differences of 20–30 ms between two columns are noise.

## Before and after

| | SQLite before | SQLite now | MySQL before | MySQL now | MariaDB now |
|---|--:|--:|--:|--:|--:|
| Home page | 33 ms | 34 ms | 42 ms | 33 ms | 49 ms |
| Home page, second language | 71 ms | 43 ms | 3.8 s | 44 ms | 56 ms |
| Blog, page 1 | 88 ms | 24 ms | 663 ms | 34 ms | 46 ms |
| Blog, page 1500 | 141 ms | 26 ms | 7.8 s | 38 ms | 53 ms |
| Blog, one category | 91 ms | 82 ms | 39 ms | 34 ms | 83 ms |
| A post | 23 ms | 29 ms | 32 ms | 26 ms | 28 ms |
| A page | 21 ms | 28 ms | 28 ms | 25 ms | 31 ms |
| Entries, page 1 | 36 ms | 39 ms | 64 ms | 59 ms | 91 ms |
| Entries, page 4000 | 41 ms | 50 ms | 12.4 s | 83 ms | 106 ms |
| An entry | - | 27 ms | 27 ms | 28 ms | 35 ms |
| Entries, second language | 50 ms | 43 ms | 3.2 s | 99 ms | 117 ms |
| Search: a word that is almost everywhere | 561 ms | 253 ms | 5.9 s | 324 ms | 324 ms |
| Search: two such words | 924 ms | 311 ms | 5.8 s | 400 ms | 371 ms |
| Search: a rare word | 6.7 s | 77 ms | 13.0 s | 38 ms | 40 ms |
| Search: nothing is found | 6.8 s | 35 ms | 11.8 s | 28 ms | 27 ms |
| Search, second language | 182 ms | 168 ms | 1.6 s | 337 ms | 187 ms |
| `sitemap.xml` | fails, out of memory | 110 ms | fails, out of memory | 364 ms | 310 ms |
| A part of the sitemap, 5,000 addresses | - | 317 ms | - | 186 ms | 186 ms |
| API: posts | 91 ms | 23 ms | 799 ms | 31 ms | 28 ms |
| API: 100 posts, page 150 | 152 ms | 33 ms | 7.9 s | 42 ms | 41 ms |
| API: entries | 33 ms | 37 ms | 82 ms | 65 ms | 63 ms |
| API: 100 entries, page 500 | 77 ms | 72 ms | 10.5 s | 130 ms | 133 ms |
| `cms_entries()`: the newest | 29 ms | 24 ms | 23 ms | 21 ms | 24 ms |
| … a filter by an option | 50 ms | 29 ms | 35 ms | 33 ms | 34 ms |
| … a range, sorted by a field | 51 ms | 64 ms | 3.8 s | 330 ms | 286 ms |
| … three filters, sorted by a field | 110 ms | 119 ms | 844 ms | 407 ms | 340 ms |
| … sorted by a field | 231 ms | 187 ms | 3.9 s | 272 ms | 251 ms |
| … sorted by the title | 158 ms | 122 ms | 3.3 s | 70 ms | 67 ms |
| … future dates, sorted by a date field | 59 ms | 70 ms | 5.7 s | 194 ms | 153 ms |
| … `count()` | 28 ms | 40 ms | 2.3 s | 65 ms | 59 ms |
| … `paginate()` | 53 ms | 51 ms | 2.0 s | 81 ms | 78 ms |
| Admin: dashboard | 34 ms | 37 ms | 35 ms | 42 ms | 36 ms |
| Admin: posts | 105 ms | 61 ms | 2.7 s | 56 ms | 66 ms |
| Admin: posts, search | 91 ms | 83 ms | 3.4 s | 79 ms | 83 ms |
| Admin: posts, sorted by the title | 111 ms | 55 ms | 2.6 s | 67 ms | 75 ms |
| Admin: editing a post | 58 ms | 56 ms | 61 ms | 83 ms | 58 ms |
| Admin: pages | 61 ms | 57 ms | 75 ms | 54 ms | 59 ms |
| Admin: entries | 84 ms | 73 ms | 375 ms | 82 ms | 87 ms |
| Admin: entries, search | 338 ms | 121 ms | 5.5 s | 132 ms | 119 ms |
| Admin: entries, sorted by a field | 261 ms | 221 ms | 4.0 s | 336 ms | 285 ms |
| Admin: entries, sorted by the date | 110 ms | 72 ms | 3.5 s | 87 ms | 89 ms |
| Admin: editing an entry | 60 ms | 62 ms | 67 ms | 67 ms | 62 ms |
| Admin: settings | 46 ms | 45 ms | 59 ms | 49 ms | 42 ms |

MariaDB was measured only after the changes.

## What was changed

- **Lists read numbers first.** The database finds the numbers of the needed records in an index, and only then reads the texts of these 10–20 records. Before, MySQL dragged the texts of all skipped rows through memory, so far pages were the slowest.
- **Indexes** for the order of the blog and of entries, for titles, and for "published, newest first". The migrations of an existing site of this size took 3 s on MySQL and 1 s on SQLite.
- **The sitemap in parts.** Up to 5,000 addresses it is one file, as before. Above that `/sitemap.xml` becomes a list of parts, 5,000 addresses each. Search engines follow such lists by themselves.
- **A word index for the search**, see below.
- The choice of the home page in the settings searches among pages instead of loading all of them.

## Search on a big site

While there are up to 2,000 records of one kind (posts, pages, entries, translations), the database looks through the texts. When there are more, the CMS builds an index of words in the background: by cron every minute, and without cron after answers to search queries. Until it is ready, the site searches the old way: slowly, but completely. For the site above building took 31 s on SQLite, 54 s on MySQL and 72 s on MariaDB, in portions, with up to 48 MB of memory.

What changes for visitors: with the index a word is found **by its beginning**. "Repair" finds "repairs", but "pair" does not find "repair". On a small site any part of a word is found.

The index makes the database bigger: for the site above by about 300 MB on MySQL and 240 MB on SQLite. If SQLite on the server is built without FTS5, the search works without the index.

Records of other modules are searched as before.

## Updating a big site

An update from the admin panel copies the database first and goes back to the copy if something fails. The copy is made in steps of about 4 s, so the 30 s limit of a hosting is not a problem.

| | SQLite | MySQL | MariaDB |
|---|--:|--:|--:|
| Copying the database | 2.8 s | 12.4 s, 4 steps | 16.8 s, 5 steps |
| Going back to the copy | 3.2 s | 62.8 s, 17 steps | 82.9 s, 22 steps |
| Size of the copy | 1.4 GB | 0.85 GB | 1.3 GB |
| Memory | 50 MB | 44 MB | 44 MB |

Going back became longer on MySQL (it was 34.5 s): the word index is written again too. Check the free space before updating a big site.

## Advice

- Switch on [ready pages](hosting.md#ready-pages) and add [cron](hosting.md).
- Do not sort tens of thousands of entries by your own field on the home page. The newest first, or by the title, is 4–13 times faster. In templates always limit `cms_entries()`.
- One address of the API returns up to 100 records. Page through them instead of asking for the same data often.
- SQLite is fast for reading, but only one change is written at a time. For a big site with several editors take MySQL or MariaDB.

## What was not checked

- Many visitors at the same time, and a real shared hosting: the measurements are from one computer.
- More than 100,000 entries, and uploads: pictures were only rows in Media, without real files.

## Measure it yourself

```bash
scripts/perf/measure.sh sqlite
DB_HOST=127.0.0.1 DB_DATABASE=cms_perf DB_USERNAME=... DB_PASSWORD=... scripts/perf/measure.sh mysql
```

The script works in a copy of the code (`/tmp/cms-perf`), fills it with invented data and prints the table: the median and the worst time, time in the database, memory, the number of queries and the slowest of them. The MySQL database must be separate and empty. The first run takes several minutes; the second argument is a filter, for example `scripts/perf/measure.sh sqlite '^search'`.
