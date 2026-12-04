# CIS 3100 Final Project Summary: Multimodal "Smart Asset" Management Platform

## Overview
This project guides students in building a cloud-native, asynchronous media management platform. Uploaded media assets are processed by containerized microservices and Google Cloud AI (Gemini via Vertex AI) to extract metadata, generate summaries/transcripts, and power semantic search.

---

## 1. Key Educational Pillars
* **Containerization & Local Dev:** Multi-stage Docker builds (Alpine/Distroless), non-root execution, and local orchestration with `docker-compose`.
* **Cloud Architecture & Eventing:** Serverless deployment on Cloud Run (HTTP routing, scale-to-zero) decoupled via Google Cloud Storage (GCS) and Pub/Sub.
* **AI Engineering:** Multimodal processing using the Vertex AI SDK (image tagging, PDF summarization, audio transcription).
* **DevOps & Security:** Automated CI/CD (Cloud Build or GitHub Actions) pushing to Artifact Registry, paired with least-privilege GCP IAM Service Accounts.

---

## 2. Project Milestones
* **Phase 1 — Local Development (Weeks 1–2):** Build a multi-service local web app using Docker networking, local file storage, and a local database.
* **Phase 2 — Decoupling (Weeks 3–4):** Introduce `ENV_MODE` to toggle between local paths and GCS buckets; trigger background workers asynchronously via GCS $\rightarrow$ Pub/Sub.
* **Phase 3 — Vertex AI & Cloud Deployment (Weeks 5–6):** Integrate the Vertex AI SDK and deploy `app-processor` and `ai-worker` to Cloud Run via Artifact Registry.

---

## 3. Architectural Grading Rubric (100 Points)

| Category | Points | Key Criteria |
| :--- | :---: | :--- |
| **1. Containerization & Building** | 25 | Multi-stage builds (10), non-root execution (5), local `docker-compose` orchestration (10). |
| **2. Cloud Architecture & Eventing** | 25 | Zero synchronous blocking (10), Cloud Run serverless execution (10), Pub/Sub brokerage (5). |
| **3. AI Integration** | 20 | Native Vertex AI SDK usage (10), JSON payload parsing & Cloud SQL state management (10). |
| **4. DevOps, CI/CD, & Security** | 15 | Zero hardcoded secrets with IAM governance (10), automated main-branch CI/CD (5). |
| **5. Functional App Experience** | 15 | Resilience to unsupported files/rate limits (10), clear frontend asset status dashboard (5). |

---

## 4. Advanced Capabilities: Vector Embeddings & Multimodal Search
* **Vector Space:** Uses `pgvector` in PostgreSQL with **768-dimensional** text embeddings and **1408-dimensional** multimodal embeddings.
* **HNSW Indexing:** Implements Hierarchical Navigable Small World (HNSW) indexes for scalable approximate nearest-neighbor lookups.
* **Cross-Modal Retrieval:** Maps text and images into a unified vector space so users can search documents or visually similar assets using either text or a query image.

---

## 5. Troubleshooting Quick Reference
* **Container Crash Loops (`CrashLoopBackOff`):** Check `docker compose logs`, verify `EXPOSE` ports and required env vars (e.g., `DB_HOST`), and ensure shell scripts use `LF` line endings.
* **Networking (`Connection Refused` / `502`):** Use Docker service names (e.g., `postgres-db`) instead of `localhost`, align DB health checks, and verify Nginx `proxy_pass` targets.
* **Missing DB Relations (`assets` not found):** Run `docker compose down -v` to clear cached volumes so PostgreSQL re-runs `init.sql`, and verify DB credentials.
* **GCP IAM Errors (`403` / `DefaultCredentialsError`):** Confirm `ENV_MODE`, check `GOOGLE_APPLICATION_CREDENTIALS` locally, and verify the service account is bound to Cloud Run in production.

---

## 6. Optimized Local Docker Volumes
To reduce host file-system latency (macOS/Windows) and prevent OOM crashes during vector operations:
* **`:delegated`** on `app-processor` prioritizes container write speed for uploads.
* **`:cached`** on `ai-worker` optimizes read performance for background processing.
* **`shm_size: '2gb'`** expands Linux shared memory for heavy vector calculations.