# Dockerfile.allinone on GKE

Manifests for running the SpiceCRM all-in-one image (Apache + PHP 8.4 + MariaDB +
Elasticsearch in one container) as a single-replica workload on GKE.

## Read this first

`Dockerfile.allinone` is a dev/demo image. Everything is in one container, on one
disk. That has hard consequences on Kubernetes:

* **`replicas: 1`, permanently.** Scaling up means a second MariaDB writing the
  same data directory. There is no HA story and no horizontal scaling here. For
  anything long-lived, use `Dockerfile.spicecrm` with Cloud SQL and a real
  Elasticsearch instead.
* **Every rollout is downtime.** The StatefulSet stops the old pod before it
  starts the new one, because the RWO disk can only be attached to one node.
* **`VOLUME` in the Dockerfile does nothing here.** Kubernetes ignores it. Without
  the `volumeMounts` in `02-statefulset.yaml`, MariaDB and Elasticsearch write to
  the pod's ephemeral layer and lose everything on restart.
* **Runs as root.** The entrypoint runs `mariadb-install-db`, `chown -R` and
  `cron`. Don't add `runAsNonRoot`. It is fine on Autopilot, which allows UID 0.

## 1. Cluster + registry access

```bash
gcloud container clusters get-credentials CLUSTER --region REGION --project PROJECT_ID
```

If the cluster and the Artifact Registry repo are in the same project, the default
node service account can usually already pull. Otherwise grant it:

```bash
gcloud artifacts repositories add-iam-policy-binding REPOSITORY \
    --location=LOCATION --project=REGISTRY_PROJECT \
    --member="serviceAccount:NODE_SERVICE_ACCOUNT" \
    --role="roles/artifactregistry.reader"
```

Confirm the tag you are about to deploy really exists:

```bash
gcloud artifacts docker images list LOCATION-docker.pkg.dev/PROJECT_ID/REPOSITORY --include-tags
```

The image must contain `linux/amd64` (or `linux/arm64` for Arm node pools) — the
build command in `docker/readme.md` builds both.

## 2. Reserve the IP and point DNS at it

```bash
gcloud compute addresses create spicecrm-ip --global --project PROJECT_ID
gcloud compute addresses describe spicecrm-ip --global --format='value(address)'
```

Create an `A` record for your hostname pointing at that address **before** you
apply the Ingress — the Google-managed certificate stays `PROVISIONING` until DNS
resolves.

## 3. Fill in the placeholders

In `02-statefulset.yaml`: the `image:` line, and `SITE_URL` / `FRONTEND_URL`.
In `04-ingress.yaml`: both occurrences of `crm.example.com`.

`SITE_URL` and `FRONTEND_URL` are baked into `api/config.php` on every container
start. They must be the URL the *browser* uses, `SITE_URL` ending in `/api`,
`FRONTEND_URL` ending in `/`. A mismatch is the usual cause of a deployment that
starts fine and then fails at login.

## 4. Deploy

```bash
kubectl apply -f 00-namespace.yaml
```

```bash
kubectl -n spicecrm create secret generic spicecrm-allinone \
    --from-literal=DB_PASSWORD="$(openssl rand -hex 16)" \
    --from-literal=ES_PASSWORD="$(openssl rand -hex 16)" \
    --from-literal=UNIQUE_KEY="$(openssl rand -hex 16)"
```

```bash
kubectl apply -f 02-statefulset.yaml -f 03-service.yaml -f 04-ingress.yaml
```

## 5. Watch it come up

First start initialises the MariaDB data directory and boots Elasticsearch before
Apache is started at all, so the pod stays un-Ready for a minute or two. The
`startupProbe` allows 6 minutes.

```bash
kubectl -n spicecrm logs -f statefulset/spicecrm-allinone
```

```bash
kubectl -n spicecrm get pod,pvc,ingress
```

The Ingress needs roughly 5-10 minutes to program the load balancer, plus up to an
hour for the managed certificate:

```bash
kubectl -n spicecrm describe managedcertificate spicecrm-allinone
```

Test before DNS/TLS are ready by going straight at the pod:

```bash
kubectl -n spicecrm port-forward statefulset/spicecrm-allinone 8080:80
```

## 6. Load the SpiceCRM database

The image creates an empty `spicecrm` database and nothing else — installing the
application itself is the same procedure as for any other deployment of this
image. To run SQL against the bundled MariaDB:

```bash
kubectl -n spicecrm exec -it statefulset/spicecrm-allinone -- mysql -uroot spicecrm
```

Per the install SQL note in the project docs, pipe files in with an explicit
charset or umlauts double-encode:

```bash
kubectl -n spicecrm exec -i statefulset/spicecrm-allinone -- mysql -uroot --default-character-set=utf8mb4 spicecrm < some_package.sql
```

## Operating notes

* **Backups.** Snapshot the PVC's underlying disk on a schedule, or `mysqldump`
  out via `kubectl exec`. One disk holds the database, the search index and all
  uploads.
* **Updating the image.** `kubectl -n spicecrm set image statefulset/spicecrm-allinone spicecrm=...:NEWTAG`. The PVC is kept; `api/cache` is
  ephemeral so the new pod starts on a cold cache, which is what you want after a
  metadata change.
* **Deleting the StatefulSet does not delete the PVC.** That is deliberate. Remove
  `pvc/data-spicecrm-allinone-0` explicitly when you really want the data gone.
* **Liveness only proves Apache is alive.** If MariaDB dies mid-life, the pod will
  not self-heal — `kubectl -n spicecrm rollout restart statefulset/spicecrm-allinone`.
* **Cron runs inside the pod** (`api/cron.php`, every minute) and logs to
  `/var/log/spicecrm-cron.log`, not to stdout: `kubectl -n spicecrm exec statefulset/spicecrm-allinone -- tail -f /var/log/spicecrm-cron.log`.
* **Memory.** 4Gi covers ES at a 1g heap plus MariaDB plus a handful of PHP
  workers at `memory_limit = 512M`. Raising `ES_JAVA_OPTS` means raising the limit
  by about twice as much. An OOM kill takes down all three services at once.
