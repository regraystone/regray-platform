# Philippine address reference data

The places a site address is picked from, read by `PhAddressSeeder`. Carried
over from the old Regray project.

| File               | Rows   | What                                                                                                                                                                       |
| ------------------ | ------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `regions.csv`      | 17     | Regions, with their official designation ("Region IV-A", "NCR").                                                                                                           |
| `provinces.csv`    | 81     | Provinces, each under its region.                                                                                                                                          |
| `cities.csv`       | 1,634  | Cities and municipalities. `province_code` is empty for the 17 of the National Capital Region and the two independent cities in no province (Isabela City, Cotabato City). |
| `barangays.csv`    | 42,046 | Barangays, each under its city or municipality.                                                                                                                            |
| `postal_codes.csv` | 1,819  | PHLPost ZIP codes and the city or municipality each serves. 60 cities and municipalities have none listed; their postal code is optional.                                  |

## Sources

- **PSGC** (Philippine Standard Geographic Code), Philippine Statistics
  Authority, as published by the PSGC API: <https://psgc.gitlab.io/api/>
  (`regions`, `provinces`, `cities-municipalities`, `barangays`).
- **Postal codes**: GeoNames, <https://download.geonames.org/export/zip/PH.zip>,
  licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
  Postal code data © GeoNames (<https://www.geonames.org>), matched to PSGC
  cities by the old Regray project.

Downloaded 2026-11-18.
