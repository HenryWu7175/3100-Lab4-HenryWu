# Run Smart Assets locally

From PowerShell in the repository root, start Docker Desktop and check that
`.env.smart-assets.local` contains
`SMART_ASSETS_DB_PASS`. Use the same password as the existing PostgreSQL
volume. For a brand-new volume, choose a local password before starting it.

Run these commands in order. Continue after each command succeeds.

```powershell
docker compose --env-file .env.smart-assets.local -f docker-compose.smart-assets.yml up -d --wait postgres-db
docker compose --env-file .env.smart-assets.local -f docker-compose.smart-assets.yml run --rm --no-deps --build ai-worker php migrate.php
docker compose --env-file .env.smart-assets.local -f docker-compose.smart-assets.yml up -d --build --wait --scale ai-worker=2
```

Open [http://localhost:8080](http://localhost:8080). Local workers use mock
processing. For verification emails, configure the SMTP settings in
`.env.smart-assets.local` and set `APP_URL=http://localhost:8080` for local links.

Editing `SMART_ASSETS_DB_PASS` does not change the password inside an existing
PostgreSQL volume. If authentication fails, restore the matching password in
the environment file or update the existing PostgreSQL role to match.

To stop the stack and keep the database and uploads:

```powershell
docker compose --env-file .env.smart-assets.local -f docker-compose.smart-assets.yml down
```
