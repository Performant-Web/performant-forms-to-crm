# Pipedrive lab answers

Recorded answers for `acme.pipedrive.com` (SPEC §12), read by `tests/e2e/fixtures/crm-lab.php`.

Written from the published reference (SPEC §16): persons and person fields (`POST /api/v2/persons`, `PATCH /api/v2/persons/{id}`, `GET /api/v2/persons/search`, `GET /api/v2/personFields` with `limit` and `cursor`) and the HTTP status codes. Their shapes (`success`, `data`, `additional_data.next_cursor`, and the error text under `error`) are not yet checked against a real account. SPEC §15.6 stays open until #31 records real answers; then these `-derived` files are replaced under the same names and no test changes.

The lab looks for `<name>.json` first, then `<name>-derived.json`. Other `*.pipedrive.com` hosts answer `404-derived.json`.

Custom person fields in the list (their keys are used by `tests/phpunit/CrmLabTest.php`):

| Key | Name | Type | Page |
| --- | --- | --- | --- |
| `lab_varchar` | Lab varchar | varchar | 1 |
| `lab_varchar_auto` | Lab varchar auto | varchar_auto | 1 |
| `lab_enum` | Lab enum | enum (not offered) | 1 |
| `lab_text` | Lab text | text | 2 |
| `lab_phone` | Lab phone | phone | 2 |
| `lab_date` | Lab date | date (not offered) | 2 |
| `lab_double` | Lab double | double (not offered) | 2 |
