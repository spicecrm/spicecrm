<p align="center">
  <a href="https://www.spicecrm.com">
    <img src="./assets/images/readme-header.jpg" width="100%" alt="SpiceCRM" />
  </a>
</p>
 
<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="./assets/images/headerimagedark.png" />
    <img src="./assets/images/headerimage.png" height="56" alt="Spice" />
  </picture>
</p>
<h2 align="center">The configurable open-source CRM and business platform</h2>
 
<p align="center">
  <a href="https://www.spicecrm.com">Website</a> ·
  <a href="https://support.spicecrm.cloud/#/docs">Documentation & Support</a> ·
  <a href="https://community.spicecrm.io/">Community</a> ·
  <a href="https://www.spicecrm.com/en/releases">Release notes</a> ·
  <a href="./docker/readme.md">Docker guide</a> ·
  <a href="./CLAUDE.md">Developer guide</a>
</p>
 
<p align="center">
  <img alt="Release" src="https://img.shields.io/badge/release-2026.02.001-blue" />
  <img alt="Angular" src="https://img.shields.io/badge/Angular-22-dd0031" />
  <img alt="PHP" src="https://img.shields.io/badge/PHP-8.2%2B-777bb4" />
  <img alt="License" src="https://img.shields.io/badge/license-AGPL--3.0-green" />
</p>
 
<br />
 
# Why SpiceCRM
 
SpiceCRM brings sales, marketing, service, projects, HR and learning together on one platform. The UI is assembled at runtime from metadata stored in the database. Layouts, fieldsets, actions, routes and access rights are set through configuration rather than code, so the system adapts to your processes and stays upgradeable.
 
- **Configure, don't fork.** The built-in Workbench edits modules, components, fieldsets and the dictionary while the system is running.
- **More than a CRM.** LMS, Scrum, employees and org charts, service tickets, reporting, document output and Collabora editing come with the core.
- **AI built in.** An AI assistant and a generative AI layer work on top of your CRM data.
- **Run it anywhere.** MySQL/MariaDB, PostgreSQL or Oracle; Docker images for amd64 and arm64, plus Kubernetes manifests.
 
### Three products. One platform.
 
<table align="center">
  <tr>
    <td align="center" width="33%">
      <a href="https://www.spicecrm.com"><img src="https://www.spicecrm.com/api/media/file/SpiceCRM_Logo_colored.svg" height="40" alt="SpiceCRM" /></a>
      <p>Sales, marketing, service, projects and billing</p>
    </td>
    <td align="center" width="33%">
      <a href="https://www.spicehcm.com"><img src="https://www.spicecrm.com/api/media/file/SpiceHCM_Logo_colored.svg" height="40" alt="SpiceHCM" /></a>
      <p>Employees, org charts, skills and learning</p>
    </td>
    <td align="center" width="33%">
      <a href="https://www.spiceqms.com"><img src="https://www.spicecrm.com/api/media/file/SpiceQMS_Logo_colored.svg" height="40" alt="SpiceQMS" /></a>
      <p>Quality management for ISO 9001 and integrated management systems</p>
    </td>
  </tr>
</table>
 
<br />
 
# Installation
 
### 🚀 One command: all-in-one
 
The public all-in-one image runs SpiceCRM, MariaDB and Elasticsearch 9 in a single container. Docker is all you need:
 
```bash
docker run -d --name spicecrm-demo -p 8080:80 spicecrm/spicecrm-allinone-core:latest
```
 
Follow the startup with `docker logs -f spicecrm-demo`. Once it prints **"Cron started"**, open **<http://localhost:8080>**.
 
To keep the database, search index and uploads when the container is recreated, add volumes:
 
```bash
docker run -d --name spicecrm-demo -p 8080:80 \
  -v spicecrm-db:/var/lib/mysql -v spicecrm-es:/var/lib/elasticsearch \
  -v spicecrm-upload:/var/www/html/api/upload -v spicecrm-media:/var/www/html/api/media \
  spicecrm/spicecrm-allinone-core:latest
```
 
To build the image yourself from this repository, see [`docker/Dockerfile.allinone`](docker/Dockerfile.allinone) and the [Docker guide](docker/readme.md).
 
> The all-in-one image is meant for local, demo and test systems: one container, one disk, no scaling. For production, use the core image below.
 
### 🐳 Self-hosting with Docker
 
| Image | Dockerfile | Use it for |
|---|---|---|
| **All-in-one** | [`docker/Dockerfile.allinone`](docker/Dockerfile.allinone) (public: `spicecrm/spicecrm-allinone-core`) | Local, demo, test. Bundles MariaDB and Elasticsearch |
| **Core** | [`docker/Dockerfile.spicecrm`](docker/Dockerfile.spicecrm) | Production. Apache + PHP 8.4, with a separate database and search engine |
| **Helper services** | [`docker/`](docker/) | Image conversion, HTML/PDF, mail parsing, Office templates, PDF diff, Collabora, socket |
 
The core image takes the `DB_*` / `ES_*` environment variables. If they are missing, it starts the web installer. Multi-platform builds, every variable, the database and search engine containers, and the Kubernetes manifests in [`docker/k8s/`](docker/k8s/) are covered in the **[Docker guide](docker/readme.md)**.
 
### 🛠 Manual installation
 
1. **Requirements:** Apache with `mod_rewrite`; PHP 8.2+ with `bcmath curl mbstring zip gd ldap intl soap opcache mailparse imagick imap` plus `mysqli`, `pgsql` or `oci8`; MySQL 8 / MariaDB, PostgreSQL or Oracle; Elasticsearch 9 or OpenSearch.
2. Put the repository in the web root. The pre-built frontend is in `app/`, and the PHP dependencies are in `api/vendor/`.
3. Open the site in a browser. The **installer** asks for the database and search engine and writes `api/config.php`.
4. Schedule `api/cron.php` to run every minute: `* * * * * cd /var/www/html/api && php -f cron.php`
 
<br />
 
# Development
 
```bash
npm install
echo "http://localhost:8080" > dev_server.url   # backend the dev server proxies /api to
npm start                                        # Angular dev server with live reload
npm run build                                    # production build into app/
```
 
| Path | What's inside |
|---|---|
| `src/` | **SpiceUI**: Angular 22 frontend (system components, object views, fields, modules, add-ons, workbench) |
| `api/` | **SpiceCRM API**: PHP backend on Slim 4. `include/` holds feature modules, `modules/` business objects, `custom/` site overrides |
| `app/` | Pre-built production frontend |
| `docker/` | Dockerfiles, entrypoints, Kubernetes manifests |
 
Architecture, coding standards for Angular and PHP, configuration rules and the commit format (`CR1002662: <Module> <what was done>`) are documented in **[CLAUDE.md](CLAUDE.md)**.
 
<br />
 
# Releases
 
SpiceCRM ships two releases a year, versioned `YYYY.NN.PPP`, each on its own `release_YYYYNNPPP` branch. Upgrade at least once a year. An upgrade becomes mandatory 24 months after a release at the latest. See the [release notes](https://www.spicecrm.com/en/releases).
 
<br />
 
# Support
 
- **Documentation & support:** user and admin documentation, plus support requests, are on the **[SpiceCRM support portal](https://support.spicecrm.cloud/#/docs)**.
- **Community:** ask questions, share solutions and talk with other SpiceCRM users and developers in the **[SpiceCRM Community](https://community.spicecrm.io/)**.
 
<br />
 
# License
 
- **Backend (`api/`):** [GNU AGPL v3](api/LICENSE)
- **Frontend (SpiceUI):** [SpiceCRM license](license/core/license.txt). Redistribution is permitted with the notice retained, and the SpiceCRM logo (min. 31×31 px, linking to the SpiceCRM website) must stay in the upper left corner of the screen.
- Third-party components keep their own licenses (`app/3rdpartylicenses.txt`, `vendor/`).
 
<br />
 
<p align="center">
  <img src="https://www.spicecrm.com/api/media/file/tuev-austria-iso-9001.png" height="70" alt="TÜV AUSTRIA: management system certified to ISO 9001:2015" />
</p>
 
<p align="center">© 2016-present SpiceCRM FlexCo</p>
 
