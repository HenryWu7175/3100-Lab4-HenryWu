# CIS 3100:Final Project Lab Report
**Project Title:** Smart Storage: Event-Driven Cloud Asset Management & Multimodal AI Portal  
**Student:** Henry Wu  
**Instructor:** Professor Justin Shi  
**Course:** CIS 3100  
**Date:** December 4, 2026  
**Source Repository:** [https://github.com/HenryWu7175/3100-Lab4-HenryWu](https://github.com/HenryWu7175/3100-Lab4-HenryWu)  
**Live Deployment URL:** [https://app-processor-wc4fyxp7vq-uc.a.run.app/index.php](https://app-processor-wc4fyxp7vq-uc.a.run.app/index.php)  

---

## 1. Executive Summary

This project integrates the authentication, email verification, multi-factor authentication (TOTP MFA), and role-based access control (RBAC) workflows from **Lab 4** with the **Smart Storage** cloud-native media processing and semantic search platform. 

Built on **Apache, PHP 8.3, PostgreSQL 16 (`pgvector`), and Google Cloud Platform (GCP)**, the deployed architecture replaces monolithic VM hosting with decoupled, serverless microservices. User-uploaded assets (JPEG, PNG, PDF, MP3, WAV) are stored privately in Google Cloud Storage (GCS) and asynchronously processed via Cloud Pub/Sub and Vertex AI (`gemini` multimodal models and vector embeddings), enabling both text-based and cross-modal image similarity search across user-scoped asset libraries.

---

## 2. System Architecture & Design

### 2.1 High-Level Pipeline
1. **Frontend & Application Tier (`app-processor` on Cloud Run):** Serves the PHP 8.3 web portal (`login.php`, `index.php`, `admin.php`), manages database-backed sessions (`auth_sessions`), handles PHPMailer SMTP verification/password resets, and streams uploads to GCS.
2. **Database Tier (`smart-assets-db` on Cloud SQL):** Managed PostgreSQL 16 instance storing user accounts, hashed verification/reset tokens, TOTP secrets, asset metadata, and vector embeddings via `pgvector`.
3. **Storage & Event Bus (`smart-assets-bkt` & `asset-upload-topic`):** Private GCS bucket configured with Uniform Bucket-Level Access and Public Access Prevention. Upon `OBJECT_FINALIZE`, GCS publishes a JSON notification to Cloud Pub/Sub.
4. **Asynchronous AI Tier (`ai-worker` on Cloud Run):** Private, non-public Cloud Run service invoked via an authenticated Pub/Sub push subscription (`asset-upload-push`). Claims `PENDING` assets, invokes Vertex AI (`AI_MODE=VERTEX`) to generate descriptions, tags, transcripts, and embeddings, and updates the record status to `COMPLETED`.
5. **CI/CD Automation (`deploy-smart-assets` on Cloud Build):** Automatically builds container images, executes integration verification (`scripts/test-smart-assets.sh`), pushes artifacts to Artifact Registry, runs PostgreSQL schema migrations (`scripts/deploy-smart-assets.sh`), and deploys revisions to Cloud Run on pushes to `master`.

### 2.2 Least-Privilege IAM & Secret Management
Rather than relying on default compute service accounts, four dedicated service accounts isolate permissions across tiers:

| Service Account | Assigned Roles & Scope | Purpose |
| :--- | :--- | :--- |
| `smart-assets-app` | `roles/cloudsql.client`, `roles/aiplatform.user`, `roles/storage.objectCreator` (bucket), `roles/secretmanager.secretAccessor` (`smart-assets-runtime-db-pass`, `smtp-pass2`) | Runs the public `app-processor` web application. |
| `smart-assets-worker` | `roles/cloudsql.client`, `roles/aiplatform.user`, `roles/storage.objectViewer` (bucket), `roles/secretmanager.secretAccessor` (`smart-assets-runtime-db-pass`) | Runs the private `ai-worker` background processor. |
| `smart-assets-migrator` | `roles/cloudsql.client`, `roles/secretmanager.secretAccessor` (`smart-assets-migration-db-pass`) | Executes temporary Cloud Run schema migration jobs as `postgres`. |
| `pubsub-invoker-sa` | `roles/run.invoker` (on `ai-worker`) | Authenticates OIDC push tokens from Pub/Sub to `ai-worker`. |

---

## 3. Cloud Infrastructure Provisioning & Deployment Steps

### 3.1 Project Initialization & API Enablement
Target GCP project `lab4-henrywu` (`projectNumber: 1047766300380`) in `us-central1` was configured and required APIs were enabled:

```bash
export PROJECT="lab4-henrywu"
export REGION="us-central1"
export BUCKET="smart-assets-bkt"
export SQL_INSTANCE="smart-assets-db"
export PROJECT_NUMBER=$(gcloud projects describe $PROJECT --format="value(projectNumber)")

gcloud config set project $PROJECT
gcloud services enable \
  artifactregistry.googleapis.com \
  cloudbuild.googleapis.com \
  run.googleapis.com \
  sqladmin.googleapis.com \
  secretmanager.googleapis.com \
  storage.googleapis.com \
  pubsub.googleapis.com \
  aiplatform.googleapis.com

gcloud artifacts repositories create smart-assets \
  --repository-format=docker \
  --location=$REGION
```

### 3.2 Cloud SQL (PostgreSQL 16) & Secret Manager Setup
A `db-f1-micro` PostgreSQL 16 instance (`smart-assets-db`) was provisioned with separate administrative (`postgres`) and least-privilege runtime (`assets_runtime`) roles. Credentials were stored in Secret Manager without trailing newlines:

```bash
export ADMIN_PASS=$(openssl rand -hex 16)
export RUNTIME_PASS="<GENERATED_RUNTIME_HEX_SECRET>"

gcloud sql instances create $SQL_INSTANCE \
  --database-version=POSTGRES_16 \
  --edition=ENTERPRISE \
  --tier=db-f1-micro \
  --region=$REGION

gcloud sql users set-password postgres --instance=$SQL_INSTANCE --password=$ADMIN_PASS
gcloud sql databases create smart_assets --instance=$SQL_INSTANCE

# Create least-privilege runtime user via Cloud SQL Proxy
gcloud sql connect $SQL_INSTANCE --user=postgres --database=smart_assets
# Executed in psql:
# CREATE ROLE assets_runtime LOGIN PASSWORD '<RUNTIME_PASS>';

# Store database and SMTP credentials in Secret Manager
printf "%s" "$ADMIN_PASS" | gcloud secrets create smart-assets-migration-db-pass --data-file=-
printf "%s" "$RUNTIME_PASS" | gcloud secrets create smart-assets-runtime-db-pass --data-file=-
printf "%s" "<GMAIL_APP_PASSWORD>" | gcloud secrets create smtp-pass2 --data-file=-
```

### 3.3 IAM, GCS Bucket, and Pub/Sub Topic Configuration
Dedicated service accounts, bucket-level permissions, and the GCS service agent publisher identity were provisioned:

```bash
export APP_SA="smart-assets-app@${PROJECT}.iam.gserviceaccount.com"
export WORKER_SA="smart-assets-worker@${PROJECT}.iam.gserviceaccount.com"
export MIGRATOR_SA="smart-assets-migrator@${PROJECT}.iam.gserviceaccount.com"
export INVOKER_SA="pubsub-invoker-sa@${PROJECT}.iam.gserviceaccount.com"
export CB_SA="${PROJECT_NUMBER}@cloudbuild.gserviceaccount.com"

gcloud iam service-accounts create smart-assets-app --display-name="Smart Assets Web App"
gcloud iam service-accounts create smart-assets-worker --display-name="Smart Assets AI Worker"
gcloud iam service-accounts create smart-assets-migrator --display-name="Smart Assets DB Migrator"
gcloud iam service-accounts create pubsub-invoker-sa --display-name="Pub/Sub Push Invoker"

# Create private GCS bucket and Pub/Sub topic
gcloud storage buckets create "gs://$BUCKET" \
  --project=$PROJECT \
  --location=$REGION \
  --uniform-bucket-level-access \
  --public-access-prevention

gcloud pubsub topics create asset-upload-topic --project=$PROJECT

# Provision GCS service identity and grant publish access
gcloud beta services identity create --service=storage.googleapis.com --project=$PROJECT
export GCS_AGENT=$(gcloud storage service-agent --project=$PROJECT)
gcloud pubsub topics add-iam-policy-binding asset-upload-topic \
  --member="serviceAccount:$GCS_AGENT" \
  --role="roles/pubsub.publisher"
```

### 3.4 Cloud Build CI/CD Pipeline Execution
The trigger `deploy-smart-assets` was connected to `HenryWu7175/3100-Lab4-HenryWu` (`master` branch) using `cloudbuild.smart-assets.yaml` with the following production substitutions:

* `_DEPLOY`: `true`
* `_REGION`: `us-central1`
* `_AI_MODE`: `VERTEX`
* `_APP_PUBLIC`: `true`
* `_APP_URL`: `https://app-processor-wc4fyxp7vq-uc.a.run.app`
* `_GCS_BUCKET`: `smart-assets-bkt`
* `_CLOUD_SQL_INSTANCE`: `lab4-henrywu:us-central1:smart-assets-db`
* `_SMTP_HOST`: `smtp.gmail.com`
* `_SMTP_PORT`: `587`
* `_SMTP_USER`: `servicehenry16@gmail.com`
* `_SMTP_FROM`: `servicehenry16@gmail.com`
* `_SMTP_SECRET`: `smtp-pass2`

Build `127ffcd1-eecc-43ad-b73d-c57de8096814` completed all five pipeline stages (`build-app`, `build-worker`, `verify`, `publish`, and `migrate-and-deploy`) in **4m 25s**, applying migrations `001`–`004` and deploying both Cloud Run services.

### 3.5 Event-Driven GCS $\rightarrow$ Pub/Sub $\rightarrow$ `ai-worker` Wiring
Once `ai-worker` was deployed, an authenticated push subscription and `OBJECT_FINALIZE` bucket notification were wired to trigger asynchronous processing:

```bash
export WORKER_URL=$(gcloud run services describe ai-worker --region=$REGION --format="value(status.url)")

gcloud run services add-iam-policy-binding ai-worker \
  --region=$REGION \
  --member="serviceAccount:$INVOKER_SA" \
  --role="roles/run.invoker"

gcloud pubsub subscriptions create asset-upload-push \
  --topic=asset-upload-topic \
  --push-endpoint="$WORKER_URL/worker.php" \
  --push-auth-service-account=$INVOKER_SA \
  --push-auth-token-audience=$WORKER_URL \
  --ack-deadline=240 \
  --min-retry-delay=10s \
  --max-retry-delay=120s

gcloud storage buckets notifications create "gs://$BUCKET" \
  --topic=asset-upload-topic \
  --event-types=OBJECT_FINALIZE \
  --payload-format=json
```

### 3.6 Bootstrapping the First Administrator Account
After registering and verifying `wuh7175@gmail.com` via email and enrolling TOTP 2FA, the account was promoted to `admin` in Cloud SQL:

```sql
UPDATE users
SET role = 'admin'
WHERE lower(email) = lower('wuh7175@gmail.com')
  AND email_verified_at IS NOT NULL;
```

---

## 4. Troubleshooting & Root-Cause Analysis

During deployment and verification, five production issues were diagnosed and resolved:

1. **Missing GCS Service Agent Identity (`INVALID_ARGUMENT`):**
   * *Cause:* On first use in a project, the Google-managed Cloud Storage service agent (`service-1047766300380@gs-project-accounts.iam.gserviceaccount.com`) does not exist until explicitly provisioned.
   * *Resolution:* Executed `gcloud beta services identity create --service=storage.googleapis.com` prior to binding `roles/pubsub.publisher` on `asset-upload-topic`.

2. **Canonical Cloud Run Domain Alignment (`-wc4fyxp7vq-uc.a.run.app` vs. `-1047766300380.us-central1.run.app`):**
   * *Cause:* Cloud Run routes both URL formats to the service, but projects with prior Cloud Run history report the legacy hash domain (`https://app-processor-wc4fyxp7vq-uc.a.run.app`) as `status.url`. Mismatched `APP_URL` values split session cookies across origins.
   * *Resolution:* Standardized `APP_URL` in both the Cloud Run revision and Cloud Build `_APP_URL` substitution to `https://app-processor-wc4fyxp7vq-uc.a.run.app` without a trailing slash.

3. **SMTP Handshake Hang & Transaction Rollback on Registration:**
   * *Cause:* `login.php` wraps registration in a PostgreSQL transaction and rolls back user insertion if verification email delivery fails. Configuring `SMTP_PORT=465` (implicit `SMTPS`) while PHPMailer negotiated explicit `STARTTLS` caused a connection timeout, returning a caught `200 OK` error banner with `0 rows` committed.
   * *Resolution:* Switched `SMTP_PORT` to `587` (`STARTTLS`), restoring sub-two-second Gmail SMTP delivery.

4. **Per-Secret IAM Scoping in Secret Manager:**
   * *Cause:* Rotating the Gmail App Password into a newly named secret (`smtp-pass2`) failed Cloud Run deployment with `Permission denied on secret` because Secret Manager IAM bindings are scoped per secret resource rather than inherited.
   * *Resolution:* Bound `roles/secretmanager.secretAccessor` on `smtp-pass2` directly to `smart-assets-app@lab4-henrywu.iam.gserviceaccount.com`.

5. **Cloud SQL Proxy Port Contention (`bind: address already in use` on `127.0.0.1:9470`):**
   * *Cause:* Exiting an interactive `psql` session with `Ctrl+C` terminated the SQL client while leaving the background `cloud-sql-proxy` process bound to local port `9470`.
   * *Resolution:* Terminated orphaned proxy instances (`pkill -f cloud-sql-proxy`) or specified an alternate local port (`--port=9471`).

---

## 5. Verification & Functional Testing Results

The following earlier end-to-end checks were performed against the live deployment (`https://app-processor-wc4fyxp7vq-uc.a.run.app`). Later features are described separately below and should not be assumed to have been individually verified in the live browser:

* **Authentication, Email Verification & MFA:** Account registration triggered automated PHPMailer verification emails via `smtp.gmail.com:587`. Verified users successfully enrolled Google Authenticator TOTP 2FA and authenticated into isolated user dashboards.
* **Event-Driven Vertex AI Processing:** Uploaded test images (`bicycle.jpg`, `WIN_20260720_00_14_02_Pro.jpg`) streamed to `gs://smart-assets-bkt`, triggered `asset-upload-push` to `ai-worker`, and transitioned asynchronously from `PENDING` $\rightarrow$ `PROCESSING` $\rightarrow$ `COMPLETED` with generated Vertex AI descriptions, tags, and vector embeddings.
* **Cross-Modal `pgvector` Semantic Search:** Querying `"man"` in `Cross-modal` search mode ranked user-scoped completed assets using cosine similarity ($1 - \text{cosine\_distance}$), returning `WIN_20260720_00_14_02_Pro.jpg` (`0.065`) ahead of `bicycle.jpg` (`0.034`).
* **Role-Based Admin Dashboard (`admin.php`):** Accessing `admin.php` as `wuh7175@gmail.com` (`role = admin`, MFA verified) displayed the Account Registry (User IDs, roles, email verification status, 2FA state, and login timestamps) and enabled promoting verified user accounts to administrator privileges.

---

## 6. Recent Features and Verification (December 2026)

The application is now branded **Smart Storage**, with an updated browser title, navigation, account email subjects, report filenames, and a storage-box favicon. Existing infrastructure resource names, such as the Cloud Run services and bucket, retain their original `smart-assets` names.

### Library, search, and usage

Owners can edit an asset's display name, private notes, favorites, collections, and personal tags, and filter their library. Text search uses Vertex AI; successful text queries appear in a private, type-filtered search-history dropdown. The dashboard displays storage usage, reserved capacity, upload counts, and status and file-type breakdowns. The Admin tab summarizes accounts, tiers, and storage usage.

### Accounts, plans, and sharing

The Account page shows account details and tier, and offers an in-page password change that requires the current password. Tier 1 includes 1 GB of storage; Tier 2 offers 5 GB for a simulated $5/month, and Tier 3 offers 10 GB for a simulated $10/month. The checkout is a demonstration: **no real payment is collected**. Users can select higher or lower tiers. Downgrading to Tier 1 removes outgoing shares; an upgrade does not restore them.

Tier 2 and Tier 3 users can share view-only asset metadata with verified users. Tier 3 users can export CSV and JSON reports. Users below the required tier see an in-app upgrade dialog with a link to the plans page. The Tier 3 dashboard promotion instead links to the creator's other websites and LinkedIn profile.

### Asset previews

The owner's library displays small JPEG and PNG thumbnails, a thumbnail of the first PDF page, and an icon for audio. Previews are generated on demand without Vertex AI and are restricted to the asset owner; shared recipients retain metadata-only access. Image and PDF rendering uses PHP GD and Poppler in the app image. The local integration test checked thumbnail dimensions and owner-only access. Some files may not render because of size or processing limits.

For previews of GCS objects, the Cloud Run app service account requires `roles/storage.objectViewer` on `smart-assets-bkt` in addition to its existing object-creation permission. The code does not grant this role automatically; the grant must be checked and applied if absent before cloud previews can work.

### Build verification and deployment issue

Cloud Build `d466e305-f4e5-4abc-826e-308e9d159b1d` built both images but failed its verification step because the Tier 3 promotion test searched the entire dashboard for "View plans," including the new upgrade dialog. Commit `c277c55` corrected the test to inspect the promotion card specifically. The complete verification script subsequently passed locally, and build `37805874-3a13-443d-8f80-895142b9c4a1` reported success through deployment. This confirms the pipeline steps, not a separate live browser smoke test of every new feature.

---

## 7. Local Development Reference

For local Docker Compose testing outside GCP, the application runs via `.env.smart-assets.local`:

```bash
docker compose --env-file .env.smart-assets.local -f docker-compose.smart-assets.yml up --build --wait --scale ai-worker=2
```
* **Local Endpoint:** `http://localhost:8080`
* **Note:** Local mock mode polls PostgreSQL directly and writes sample metadata without invoking live Vertex AI embeddings.