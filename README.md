<div align="center">

# Netra (เนตรา)

**Automated Network Topology & Live IT Monitoring Platform**

[![License: MIT](https://img.shields.io/badge/License-MIT-10B981.svg)](./LICENSE)
[![Laravel](https://img.shields.io/badge/Laravel-11.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![Vue 3](https://img.shields.io/badge/Vue.js-3.5_TypeScript-4FC08D?logo=vuedotjs&logoColor=white)](https://vuejs.org)
[![Go](https://img.shields.io/badge/Go-1.22%2B_Poller-00ADD8?logo=go&logoColor=white)](https://go.dev)
[![TimescaleDB](https://img.shields.io/badge/PostgreSQL_17-TimescaleDB-FDB515?logo=postgresql&logoColor=black)](https://www.timescale.com)
[![Docker Compose](https://img.shields.io/badge/Docker-Compose_Ready-2496ED?logo=docker&logoColor=white)](./docker-compose.yml)

**Netra** is an open-source Network Operations Center (NOC) monitoring and automated Layer-2/Layer-3 topology discovery platform. It replaces static Visio / Draw.io network diagrams with a **live, self-updating interactive network map** powered by **SNMP v2c/v3** and **ICMP**.

---

**Netra (เนตรา)** คือแพลตฟอร์ม Open Source สำหรับสร้างผังเครือข่ายอัตโนมัติ (Auto-Topology) และเฝ้าระวังโครงสร้างพื้นฐานไอทีแบบเรียลไทม์ ออกแบบมาเพื่อแก้ปัญหาการวาดผังเครือข่ายด้วยมือที่ไม่อัปเดตตามสายสัญญาณจริง พร้อมระบบแจ้งเตือนเหตุขัดข้องแบบ Rich Flex Message ผ่าน **LINE Messaging API**

</div>

---

## ✨ Key Features (จุดเด่นของระบบ)

- **🗺️ Automated Tiered Topology Discovery**
  - **Tier 1 (Confirmed Links):** Discovers exact port-to-port connections via **LLDP-MIB** and **CISCO-CDP-MIB**, including **IEEE 802.3ad LAG / Port-Channel** grouping (`20G x2`).
  - **Tier 2 (Estimated Links):** Correlates **BRIDGE/Q-BRIDGE MAC Forwarding Tables** with **ARP Tables** to map servers, NAS appliances, hypervisors (Proxmox / ESXi), and iDRAC/iLO ports while automatically filtering uplink trunks.
- **⚡ High-Concurrency Go Poller Daemon**
  - Lightweight Go worker pool (`< 50 MB` RAM) running a **60-second Fast Telemetry Loop** (ICMP Latency, 64-bit `ifHCInOctets`/`ifHCOutOctets`, Port Status, Interface Errors) and a **5-minute Topology Discovery Loop**.
  - Built-in **Anti-Spike Guard** to prevent bogus traffic spikes caused by device reboots (`sysUpTime` resets), counter wraps, or firmware glitches.
- **🌑 NOC Dark Mode Interactive Portal**
  - Built with **Laravel 11 + Inertia.js + Vue 3 (TypeScript) + Vue Flow + ELK.js** for real-time bandwidth visualization, auto-layout, shared layout persistence, and PNG diagram export.
- **🔐 Decoupled Credential Security Boundary**
  - SNMP v2c/v3 and LINE Messaging API secrets are encrypted at rest in PostgreSQL using AES-256 (`Crypt::encryptString`). The Go Poller never touches Laravel's `APP_KEY`—it fetches decrypted targets into RAM over an authenticated internal Docker network endpoint (`X-Netra-Poller-Token`).
- **📲 Smart NOC Alerting via LINE Messaging API**
  - Rich **LINE Flex Message** cards (`Critical`, `Warning`, `Resolved`) with anti-storm **Alert Aggregation**, per-fingerprint **Cooldown**, **Quiet Hours**, and automatic `groupId` discovery via Webhook.

---

## 🏗️ System Architecture

```mermaid
flowchart TB
    Devices["Network Infrastructure (Switches, Firewalls, APs, NAS, Proxmox, iDRAC)"]
    Poller["netra-poller (Go Daemon | CAP_NET_RAW)<br/>Fast Loop (60s): ICMP + IF-MIB 64-bit HC<br/>Slow Loop (5m): LLDP / CDP / LAG / MAC+ARP"]
    DB[("netra-db<br/>PostgreSQL 17 + TimescaleDB")]
    Redis[("netra-redis<br/>Redis 7 Pub/Sub & Queue")]
    Web["Laravel 11 Platform<br/>(netra-web, netra-reverb, netra-queue)"]
    UI["NOC Web Browser<br/>Vue 3 + Vue Flow + ELK.js"]
    LINE["LINE Messaging API<br/>NOC Group Flex Alerts"]

    Devices <-->|"SNMP v2c/v3 & ICMP"| Poller
    Poller -->|"1. GET /api/internal/poller/targets"| Web
    Poller -->|"2. Batch CopyFrom / Upsert"| DB
    Poller -->|"3. Publish netra:telemetry"| Redis
    Web <--> DB
    Redis --> Web
    Web <-->|"HTTPS + WebSocket (Reverb)"| UI
    Web -->|"Push / Reply Flex Message"| LINE
```

---

## 🛠️ Tech Stack

| Layer | Technology | Purpose |
| :--- | :--- | :--- |
| **Web Backend** | PHP 8.3+, Laravel 11 | Auth/RBAC, Device Inventory CRUD, AES-256 Credential Encryption, Alert Engine, REST APIs |
| **Realtime Bus** | Laravel Reverb + Redis 7 | Live WebSocket telemetry broadcasting & background job queues |
| **Frontend SPA** | Vue 3 (`<script setup>`), Inertia.js, TypeScript, Tailwind CSS | NOC Dark Mode UI, Inventory Management, Port/MAC Lookup |
| **Diagram Engine** | Vue Flow (`@vue-flow/core`) + ELK.js | Interactive Network Topology Canvas, Auto-Layout & PNG Export |
| **Poller Daemon** | Go 1.22+ (`gosnmp`, `pro-bing`, `pgx/v5`, `go-redis/v9`) | Concurrent ICMP & SNMP v2c/v3 polling, Anti-Spike metrics & Topology Correlator |
| **Database** | PostgreSQL 17 + TimescaleDB | Relational inventory/topology storage + compressed Hypertable time-series metrics |
| **Alerting** | LINE Messaging API | NOC Flex Message notifications, retry-key idempotency & anti-spam guard |

---

## 🚀 Quick Start (Docker Compose)

### Prerequisites
- [Docker](https://docs.docker.com/get-docker/) & **Docker Compose v2+**
- Minimum recommended host resources: **2 vCPU, 4 GB RAM**

### 1. Clone the Repository
```bash
git clone https://github.com/Sakeerin/Netra.git
cd Netra
```

### 2. Configure Environment Variables
```bash
cp .env.example .env
```
Update `.env` and set a strong `APP_KEY` and `NETRA_POLLER_TOKEN` (64-character random string), or generate an `APP_KEY` once containers start.

### 3. Build and Launch All 6 Services
```bash
docker compose up -d --build
```
If `APP_KEY` was left blank in `.env`, generate one inside `netra-web`:
```bash
docker compose exec netra-web php artisan key:generate
```

### 4. Access Netra NOC
- **Web UI:** [http://localhost:8000](http://localhost:8000)
- **Default Admin Account** *(seeded automatically when DB is empty)*:
  - **Email:** `admin@netra.local`
  - **Password:** `password`

> ⚠️ **Production Security Note:** Always change the default admin password, `DB_PASSWORD`, and `NETRA_POLLER_TOKEN` immediately before exposing the instance to your corporate network.

---

## 💻 Local Development & Testing

```text
Netra/
├── docker-compose.yml              # 6-service production/dev stack
├── .env.example                    # Environment configuration template
├── netra_project_specification.md  # Full technical specification & DB/SNMP design
├── poller/                         # Go Concurrent Poller Daemon
│   ├── cmd/poller/main.go          # Fast/Slow scheduler & worker pool
│   └── internal/                   # config, ping, snmp, correlator, storage
└── web/                            # Laravel 11 + Inertia.js + Vue 3 (TypeScript)
    ├── app/                        # Models, Controllers, Services, Middleware
    ├── database/                   # PostgreSQL 17 + TimescaleDB migrations & seeders
    ├── resources/js/               # NOC Dark Mode Vue 3 pages & components
    └── tests/                      # PHPUnit Feature & Unit test suites
```

### Run Web Tests & Type Checks
```bash
cd web
composer install
npm install

# Run PHPUnit test suite
php artisan test

# Run Vue 3 TypeScript strict check & Vite production build
npm run typecheck
npm run build
```

### Run Go Poller Unit Tests
```bash
cd poller
go test -v ./...
```

---

## 🗺️ Project Roadmap

- [x] **Phase 1 — Infrastructure, Inventory & Core Poller**
  - Monorepo & 6-container Docker Compose (`TimescaleDB`, `Redis`, `Web`, `Reverb`, `Queue`, `Poller` with `CAP_NET_RAW`)
  - Full 9-table schema with TimescaleDB Hypertable compression & 90-day retention
  - NOC Dark Mode Auth, Dashboard & Device Inventory CRUD (encrypted SNMP v2c/v3 + Live SNMP/ICMP Connection Probe)
  - Internal Poller Target API (`X-Netra-Poller-Token`) & Go Fast Telemetry Loop (60s ICMP + 64-bit `IF-MIB` + Anti-Spike Guard)
- [x] **Phase 2 — Auto-Topology Engine & Interactive Vue Flow MVP**
  - Slow Loop LLDP/CDP Scanner, LAG Grouping, MAC/ARP Scanner & Tier 1 / Tier 2 Correlator
  - Interactive Vue Flow NOC Canvas (`DeviceNode`, `TrafficEdge`, `GroupClusterNode`) + ELK.js Auto-Layout + Shared Layout Persistence + PNG Export
- [ ] **Phase 3 — Real-time Telemetry, Audit Views & LINE Messaging Alerting**
  - Live WebSocket patching via Laravel Reverb (`netra:listen-telemetry`) & animated traffic edges
  - Link Audit Table, Port/MAC/ARP Search, Device Detail Drawer with historical TimescaleDB charts
  - Alert Evaluator + LINE Messaging API Flex Message notifications, Webhook `groupId` discovery & Anti-Storm Aggregation
- [ ] **Phase 4 — Enterprise Expansion**
  - Bandwidth Capacity & Headroom Forecasting, Automated Weekly Health PDF/LINE Reports, Proxmox/iDRAC/SSL Probes

For complete architectural details, database DDL, SNMP OIDs, and correlation algorithms, see [netra_project_specification.md](./netra_project_specification.md).

---

## 🤝 Contributing

Contributions, issues, and feature requests are welcome!

1. Fork the repository
2. Create your feature branch (`git checkout -b feature_your_module`)
3. Commit your changes with a clear message (`git commit -m "feat(poller): add MikroTik Neighbor discovery support"`)
4. Push to the branch (`git push origin feature_your_module`)
5. Open a Pull Request

---

## 📄 License

Distributed under the **MIT License**. See [`LICENSE`](./LICENSE) for more information.
