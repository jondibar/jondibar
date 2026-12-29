Orte ab etwa 1000 Einwohnern von [GeoNames](https://www.geonames.org), gekürzt und umgeformt mit `dev/make-places.mjs`.
Lizenz der Daten: [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/).

- `places.tsv`: id, Breite, Länge, Radius in km, Land, Name, deutscher Name (falls anders). Nach Feldern von 1 Grad sortiert.
- `places.idx`: Für jedes Feld, wo es in `places.tsv` beginnt (uint32, little endian).
