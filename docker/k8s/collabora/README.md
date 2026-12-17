# Office Editor (Collabora + token gate) on GKE

Manifests for running the SpiceCRM office editor on GKE: one pod with two containers.

* **gate** (`Dockerfile.collaboragate`) receives all traffic and lets a request through only with an access token SpiceCRM signed.
* **collabora** (`Dockerfile.collabora`) runs next to it and is reachable only from the gate on `127.0.0.1:9980`; its port is not part of the Service.

The Service is published through a GCE Ingress with a Google-managed certificate on its own host, `collabora.example.com`. See the "Office Editor" section in `docker/readme.md` for how the pieces work together (WOPI, token gate, proof keys).

## Read this first

* **One replica.** Everyone editing the same document has to reach the same Collabora, otherwise they edit separate copies and the last save wins. The GCE load balancer can stick a *browser* to a pod, but not a *document*. Scale the pod up (CPU, memory) rather than out. One pod with 2 vCPU / 4 GiB should carry a few dozen open documents. See "More than one pod" below.
* **Every rollout is a short interruption.** `strategy: Recreate` stops the old pod before the new one starts, so there are never two Collaboras side by side. Collabora saves the open documents on shutdown (`terminationGracePeriodSeconds: 90`), and the editors reconnect.
* **Sandbox.** Collabora keeps every open document in its own chroot jail, built by its `coolforkit-caps` helper. The helper needs `CHOWN`, `FOWNER` and `SYS_CHROOT` - part of the default container capabilities on GKE Standard and Autopilot. It gets them through file capabilities, which `allowPrivilegeEscalation: false` would switch off, so the Collabora container keeps it `true`. `SYS_ADMIN` is not needed. Without it Collabora logs `CLONE_NEWUSER unshare failed (EPERM)` and copies its jail templates instead of bind-mounting them, which only costs some start time.
* **The proof key is part of the image.** Every build of `Dockerfile.collabora` creates a new one, so keep the image in a private registry. SpiceCRM picks up a new key on its own after a rollout.

## 1. Cluster + registry access

```bash
gcloud container clusters get-credentials CLUSTER --region REGION --project PROJECT_ID
```

If the cluster and the Artifact Registry repo are in the same project, the default node service account can usually already pull. Otherwise grant it:

```bash
gcloud artifacts repositories add-iam-policy-binding spicecrm \
    --location=REGION --project=REGISTRY_PROJECT \
    --member="serviceAccount:NODE_SERVICE_ACCOUNT" \
    --role="roles/artifactregistry.reader"
```

## 2. Build and push both images

GKE nodes are `amd64` - on Apple Silicon build with `buildx`:

```bash
gcloud auth configure-docker REGION-docker.pkg.dev

docker buildx build --platform linux/amd64 \
    -t REGION-docker.pkg.dev/PROJECT_ID/spicecrm/spicecrm-collabora:26.04.6.1.1 \
    -f docker/Dockerfile.collabora . --push

docker buildx build --platform linux/amd64 \
    -t REGION-docker.pkg.dev/PROJECT_ID/spicecrm/spicecrm-collabora-gate:1.0.0 \
    -f docker/Dockerfile.collaboragate . --push
```

Confirm the tags exist:

```bash
gcloud artifacts docker images list REGION-docker.pkg.dev/PROJECT_ID/spicecrm --include-tags
```

## 3. Static IP and DNS

```bash
gcloud compute addresses create spicecrm-office-ip --global --project PROJECT_ID
gcloud compute addresses describe spicecrm-office-ip --global --project PROJECT_ID --format='value(address)'
```

Point an A record for `collabora.example.com` at that address. The managed certificate only becomes active once it resolves.

## 4. Fill in the manifests

Replace every `# REPLACE` in:

| File                 | What |
|----------------------|------|
| `02-deployment.yaml` | both image paths |

The allowed SpiceCRM instances are already set for every `*.example.com` and `*.example.org` host; see "Allowed SpiceCRM instances" below.

## 5. Namespace and secret

The gate and SpiceCRM share one secret. Keep it in Secret Manager and create the Kubernetes Secret from it:

```bash
kubectl apply -f docker/k8s/collabora/00-namespace.yaml

openssl rand -hex 32 | tr -d '\n' | gcloud secrets create collabora-gate-secret --data-file=- --project=PROJECT_ID

kubectl -n spicecrm-office create secret generic collabora-gate-secret \
    --from-literal=GATE_SECRET="$(gcloud secrets versions access latest --secret=collabora-gate-secret --project=PROJECT_ID)"
```

(`01-secret.example.yaml` shows the shape; don't commit a filled copy. With the Secret Manager add-on for GKE the secret can be mounted directly instead.)

## 6. Deploy

```bash
kubectl apply -f docker/k8s/collabora/02-deployment.yaml
kubectl apply -f docker/k8s/collabora/03-service.yaml
kubectl apply -f docker/k8s/collabora/04-ingress.yaml

kubectl -n spicecrm-office rollout status deployment/spicecrm-collabora
kubectl -n spicecrm-office get managedcertificate spicecrm-collabora   # wait for Active
kubectl -n spicecrm-office get ingress spicecrm-collabora                # ADDRESS = the static IP
```

The `BackendConfig` in `03-service.yaml` sets the load balancer timeout to 3600 s (the longest an editor websocket stays open before it reconnects) and its health check to the gate's `/healthz`.

## 7. Check the gate from outside

```bash
curl -s https://collabora.example.com/healthz                                                # -> ok
curl -s -o /dev/null -w "%{http_code}\n" https://collabora.example.com/hosting/discovery     # -> 403 without the secret
curl -s -o /dev/null -w "%{http_code}\n" -H "X-SpiceCRM-Gate: $(gcloud secrets versions access latest --secret=collabora-gate-secret --project=PROJECT_ID)" \
    https://collabora.example.com/hosting/discovery                                          # -> 200
curl -s -o /dev/null -w "%{http_code}\n" -X POST https://collabora.example.com/cool/convert-to/pdf   # -> 403
```

## 8. Configure SpiceCRM

Administration > *Document Management > Collabora Editor*:

| Name           | Value |
|----------------|-------|
| `serviceUrl`   | `https://collabora.example.com` |
| `wopiHostUrl`  | the instance's api as Collabora reaches it, e.g. `https://acme.example.com/api` |
| `accessSecret` | `gcloud secrets versions access latest --secret=collabora-gate-secret --project=PROJECT_ID` |

The SpiceCRM api must answer the WOPI calls with the `force-authorization-none` header rule from `api/.htaccess`, which is included in `Dockerfile.spicecrm`. Behind another proxy, add the same rule there.

Then check the round trip: open a document with the editor type *Office-Editor*, click *ändern*, change something, save, close - the PDF in the record view shows the change.

**SpiceCRM in the same cluster:**
* Collabora may reach the api through its internal Service name instead of the public url. Add that internal host as another aliasgroup and set `wopiHostUrl` to it (e.g. `http://spicecrm.spicecrm.svc.cluster.local`, `.../api`), so Collabora calls the api without going through the load balancer.
* `serviceUrl` may likewise be the internal gate url (`http://spicecrm-collabora.spicecrm-office.svc.cluster.local`). The browser still gets the public editor urls, because Collabora builds them from `server_name`.

## Allowed SpiceCRM instances

One Collabora serves every SpiceCRM instance under `*.example.com` and `*.example.org`:

* `aliasgroup1` / `aliasgroup2` decide which hosts Collabora loads files from: `https://.*\.example\.com` and `https://.*\.example\.org`. The host part is a regular expression that has to match the whole host name, so `acme.example.com.evil.com` is refused. Keep one domain per group: hosts in one group are treated as the same server. Another domain gets `aliasgroup3`.
* `frame-ancestors` in `extra_params` decides which frontends may embed the editor: `https://*.example.com https://*.example.org`.
* All instances use the same gate secret as `accessSecret`, so a token signed by one instance is valid at the gate for all of them. Each token therefore carries the `wopiHostUrl` of the instance that issued it, and an instance answers the WOPI calls only for its own tokens (401 otherwise). Set `wopiHostUrl` per instance to its own api url.
* An instance on another domain (e.g. a customer's own host) needs its own group, its frontend in `frame-ancestors`, and a rollout.

## Updating

```bash
kubectl -n spicecrm-office set image deployment/spicecrm-collabora \
    collabora=REGION-docker.pkg.dev/PROJECT_ID/spicecrm/spicecrm-collabora:NEW_TAG \
    gate=REGION-docker.pkg.dev/PROJECT_ID/spicecrm/spicecrm-collabora-gate:NEW_TAG
```

To rotate the secret, add a new Secret Manager version, recreate the Kubernetes Secret, restart the deployment (`kubectl -n spicecrm-office rollout restart deployment/spicecrm-collabora`) and enter the new value in SpiceCRM. Editors already open get 403 and have to be opened again.

## More than one pod

Running several Collabora pods needs a router that sends every request of a document to the same pod, by hashing on the `WOPISrc` query parameter. The editor page and its websocket both carry it. The GCE Ingress cannot do that; its session affinity works per client or cookie, not per document.

Options, from least to most effort:

1. **One deployment per SpiceCRM installation**, each with one pod - the simplest way to spread load.
2. **Collabora's official Helm chart** (`collabora-online` from `https://collaboraonline.github.io/online/`), which configures hashing on `WOPISrc` for its supported ingress controllers. Put the gate in front as its own Deployment, or reproduce its path rules in the ingress.
3. **The gate as router**: run Collabora as a StatefulSet with N pods, and add an `upstream` with `hash $arg_WOPISrc consistent;` over the pod DNS names to `gate.conf.template`. Not built yet.
