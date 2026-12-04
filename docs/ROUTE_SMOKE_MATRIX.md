# Route Smoke Test Matrix (Phase 8.3)

Generated automatically by `tests/Feature/RouteSmokePerRoleTest.php` across **126** GET routes (`storage/{path}`, `reset-password/{token}`, and `up` excluded).

| Role | admin | coordinator | staff | client | customer | shared/public |
|---|---|---|---|---|---|---|
| `admin` | 200:56 | 403:14 | 403:13 | 403:19 | 403:13 | 200:8, 302:3 |
| `staff` | 403:56 | 403:14 | 200:13 | 403:19 | 403:13 | 200:6, 302:3, 403:2 |
| `coordinator` | 403:56 | 200:14 | 403:13 | 403:19 | 403:13 | 200:5, 302:2, 403:4 |
| `corporate_primary` | 403:56 | 403:14 | 403:13 | 200:19 | 403:13 | 200:5, 302:3, 403:3 |
| `corporate_secondary` | 403:56 | 403:14 | 403:13 | 200:18, 403:1 | 403:13 | 200:5, 302:2, 403:4 |
| `individual` | 403:56 | 403:14 | 403:13 | 403:19 | 200:13 | 200:5, 302:3, 403:3 |
| `guest` | 302:56 | 302:14 | 302:13 | 302:19 | 302:13 | 200:4, 302:7 |
