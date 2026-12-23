# Rekam Medis 2 (demo-only)

`Rekam Medis 2` is a separate print route. The existing `Rekam Medis`, `Rekam Medis Salinan`, and `Generate Semua Rekam Medis (ZIP)` paths keep their existing signature pools and behavior.

## Fail-closed demo access

Use this flow only on an isolated non-production database containing synthetic or anonymized registrations. It must not be enabled for actual patient records. The new button is shown only when all of these are true:

- `REKAM_MEDIS_2_DEMO_ENABLED=true`;
- `APP_ENV` is set and is not `production` or `prod`;
- `REKAM_MEDIS_2_DEMO_NOREGISTRATIONS` contains the exact registration number(s) approved for demo use, comma-separated.

Example `backend/.env` values (replace the example with synthetic/anonymized test registrations):

```dotenv
APP_ENV=demo
REKAM_MEDIS_2_DEMO_ENABLED=true
REKAM_MEDIS_2_DEMO_NOREGISTRATIONS=DEMO-REG-001,DEMO-REG-002
```

The backend checks the flag, non-production environment, and exact registration allow-list again on every request; other registrations receive 404. The TM page reads the same settings from process environment variables or `backend/.env`. If that file is outside its default paths, set `SIMRS_BACKEND_ENV` to its path. Refresh Laravel's config cache after changing the backend settings.

The TM click handler also performs the existing SPRI and Asesmen Sementara preparation steps before printing. Those operations can create or repair records, so the registration allow-list and isolated test database are required; do not put real patient registrations in the list.

## Signature and Resume behavior

The supplied `ttd_asli.zip` assets are stored under `backend/public/img/doctor-signatures-v2/`: 18 signer folders, 100 PNG variants in each. The new flow selects only from the matching existing name-token pool. Unmatched or ambiguous names do not borrow another person's pool and fall back to the existing saved/bundled signature. The 100 Sylvana demo variants also receive a one-pixel alpha-mask erosion to make the strokes thinner; the source archive and `backend/resources/ttd-salinan/` pool used by Rekam Medis Salinan remain unchanged.

The new flow appends the latest active, non-template `resumeMedis` record for the allow-listed registration once. The standard selected signature is placed over about 28–32% of the 105 pt QR area, centered with small jitter and rotation. Sylvana is rendered at 70% of that linear size (about 14–16% QR area), and Reja at 80% (about 18–21% QR area). As requested, this is visual-first and may make that QR/barcode unreadable. The legacy print route and Generate All keep their existing Resume behavior and placement.
