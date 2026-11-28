# Netra — Automated Network Topology & Live IT Monitoring System

> **Document Purpose:** เอกสารสรุปภาพรวม สเปกทางเทคนิค สถาปัตยกรรมฐานข้อมูล อัลกอริทึมการสร้างผังเครือข่ายอัตโนมัติ (Auto-Topology) ระบบแจ้งเตือนผ่าน LINE Messaging API และแผนการพัฒนาแบบแบ่งเฟส สำหรับใช้เป็น Source of Truth เพื่อให้ AI Agent (Antigravity) และทีมพัฒนาสามารถสร้างระบบ **Netra** ได้ถูกต้อง ครบถ้วน และพร้อมใช้งานจริงในระดับ Production

## 1. ข้อมูลทั่วไปของโปรเจกต์ (Project Overview)

* **ชื่อโปรเจกต์:** **Netra** (เนตรา)
* **คำอธิบายสั้น (Tagline):** Automated Network Topology & Live IT Monitoring Platform
* **รายละเอียดโปรเจกต์:**
  **Netra** คือระบบตรวจสอบและเฝ้าระวังโครงสร้างพื้นฐานเครือข่าย (Network & IT Monitoring) ที่ออกแบบมาเพื่อแก้ปัญหาการวาดผังเครือข่ายด้วยมือ (เช่น Visio/Draw.io) ซึ่งใช้เวลานาน ไม่อัปเดตเมื่อมีการเปลี่ยนสายสัญญาณ และไม่เชื่อมโยงกับสถานะการทำงานจริงของอุปกรณ์

  ระบบจะทำหน้าที่ดึงข้อมูลจากอุปกรณ์เครือข่ายโดยอัตโนมัติผ่าน **SNMP v2c/v3** และ **ICMP** เพื่อวิเคราะห์ความสัมพันธ์ของการเชื่อมต่อสายสัญญาณ (LLDP, CDP, LAG, MAC Table, ARP Table) แล้วแปลงเป็น **Interactive Network Diagram แบบเรียลไทม์** ในโทนสี NOC Dark Mode แสดงชื่อพอร์ตต้นทาง-ปลายทาง ความเร็วสาย เปอร์เซ็นต์การใช้งานทราฟฟิก แอนิเมชันการไหลของข้อมูล สถานะสายหลุด/อุปกรณ์ดับ พร้อมระบบแจ้งเตือนแบบ Rich Flex Message ผ่าน **LINE Messaging API** และตารางตรวจสอบพอร์ต/MAC ในแพลตฟอร์มเดียว

## 2. วัตถุประสงค์และเป้าหมาย (Objectives & Goals)

### 2.1 วัตถุประสงค์ (Objectives)

1. **สร้างผังเครือข่ายอัตโนมัติ (Auto-Discovery & Auto-Topology):** ลดภาระงานเอกสารของทีม IT โดยดึงโครงสร้างการเชื่อมต่อสายระหว่าง Core/Distribution/Access Switch, Firewall, Access Point, Server, NAS และ Hypervisor มาวาดเป็นแผนผังให้เอง
2. **มองเห็นสถานะและทราฟฟิกแบบเรียลไทม์ (Real-time Visibility):** เชื่อมข้อมูลการมอนิเตอร์จริง (Ping Latency, Port Status, Bandwidth Utilization, Port Errors, LAG Health) เข้ากับเส้นและโหนดบนแผนผังโดยตรง
3. **รองรับข้อมูลเครือข่ายที่ไม่สมบูรณ์ (Resilient Discovery):** แยกแยะระดับความน่าเชื่อถือของลิงก์ได้อย่างชัดเจนระหว่างลิงก์ที่ยืนยันจาก LLDP/CDP (เส้นทึบ), ลิงก์ที่สันนิษฐานจาก MAC+ARP (เส้นประ), อุปกรณ์นอกระบบที่ประกาศตัวผ่าน LLDP และอุปกรณ์ที่ยังไม่ทราบตำแหน่ง
4. **แจ้งเตือนเหตุขัดข้องอย่างชาญฉลาด (Smart NOC Alerting):** แจ้งเตือนเหตุอุปกรณ์ดับ สายหลุด ทราฟฟิกสูง หรือ LAG ผิดปกติเข้ากลุ่มทีม IT ผ่าน **LINE Messaging API** ในรูปแบบการ์ด Flex Message ที่อ่านง่าย พร้อมกลไกป้องกัน Alert Storm และแจ้งเตือนเมื่อระบบกลับมาปกติ (Resolved)

### 2.2 เป้าหมายและขอบเขตการใช้งาน (Goals & Target Scope)

* **ขนาดเครือข่ายเป้าหมาย:** 15 – 30 อุปกรณ์ (รองรับการสเกลได้ถึง 100 – 500+ อุปกรณ์โดยไม่ต้องเปลี่ยนสถาปัตยกรรม)
* **ประเภทอุปกรณ์ที่รองรับ:** Switch (Cisco, Dell, Aruba, MikroTik ฯลฯ), Firewall, Wireless Access Point, Server, NAS, Hypervisor (Proxmox/ESXi), Out-of-Band Management (iDRAC/iLO) และ IP Phone
* **ความถี่ในการเก็บข้อมูล:**
  * **Fast Telemetry Loop:** ทุก 60 วินาที (Ping, Interface Status, 64-bit Traffic Counters, Interface Errors)
  * **Topology Discovery Loop:** ทุก 5 – 10 นาที (LLDP, CDP, LAG, MAC/FDB, ARP)
* **ความเสถียรและทรัพยากร:** รันทำงานต่อเนื่อง 24/7 ด้วย Docker Compose บนเซิร์ฟเวอร์สเปกเริ่มต้นเพียง 2–4 vCPU, RAM 4 GB (ตัว Go Poller ใช้ RAM น้อยกว่า 50 MB)

## 3. เครื่องมือและเทคโนโลยีที่ใช้ในการพัฒนา (Tech Stack)

เลือกใช้สถาปัตยกรรมแบบ **Decoupled Poller + Enterprise Web Portal** เพื่อให้ฝั่งเว็บจัดการระบบองค์กรได้ครบและฝั่ง Poller ทำงานได้เสถียรสูงสุด

| Layer | เทคโนโลยี / ไลบรารี | เวอร์ชัน / รายละเอียด | บทบาทหน้าที่ |
| :--- | :--- | :--- | :--- |
| **Web Backend** | **PHP / Laravel** | PHP 8.3+, Laravel 11 | จัดการ Auth/RBAC, CRUD อุปกรณ์, เข้ารหัส SNMP/LINE Credentials, Alert Engine, Queue, Reports และ API |
| **Realtime Server** | **Laravel Reverb** | Official Laravel WebSocket | กระจายข้อมูล Telemetry และสถานะลิงก์/อุปกรณ์จาก Redis ไปยังหน้าเว็บแบบ Real-time |
| **Frontend SPA** | **Inertia.js + Vue 3** | Vue 3 (`<script setup>`), TypeScript, Tailwind CSS | UI ระบบจัดการทั้งหมดในธีม NOC Dark Mode |
| **Diagram Engine** | **Vue Flow (XYFlow)** | `@vue-flow/core`, `background`, `controls`, `minimap` | แสดง Interactive Network Diagram, Custom Dark Mode Nodes และ Animated Traffic Edges |
| **Auto-Layout & Export** | **ELK.js + html-to-image** | `elkjs` (Layered Algorithm), `html-to-image` | จัดเรียงผังเครือข่ายอัตโนมัติ (Core $\rightarrow$ Access $\rightarrow$ Endpoint) และส่งออกแผนผังเป็นไฟล์ PNG |
| **Poller Daemon** | **Go (Golang)** | Go 1.22+, `gosnmp/gosnmp`, `prometheus-community/pro-bing`, `pgx/v5`, `go-redis/v9` | ดึงข้อมูล ICMP & SNMP แบบ Concurrent (Goroutine Worker Pool), รัน Topology Correlator และยิงข้อมูลลง DB/Redis |
| **Database** | **PostgreSQL + TimescaleDB** | PostgreSQL 17 + TimescaleDB Extension | เก็บทั้ง Relational Data (Inventory, Topology, Layouts, Alerts) และ Time-Series Metrics (Hypertable + Compression + Retention) |
| **Cache & Message Bus** | **Redis** | Redis 7 Alpine | เป็น Pub/Sub Channel ระหว่าง Go Poller กับ Laravel Reverb รวมถึง Laravel Queue, Alert Cooldown Cache |
| **Alerting Integration** | **LINE Messaging API** | LINE OA v2 REST API + Flex Message + Webhook | ส่งการ์ดแจ้งเตือน NOC เข้า LINE Group/User ของทีม IT พร้อมรองรับ Webhook ช่วยหา `groupId` และระบบกันสแปม |
| **Deployment** | **Docker & Docker Compose** | Multi-container Compose | รันทั้ง 6 Services (`netra-web`, `netra-reverb`, `netra-queue`, `netra-poller`, `netra-db`, `netra-redis`) |

## 4. สถาปัตยกรรมระบบและการสื่อสาร (System Architecture)

### 4.1 High-Level Architecture Diagram

```text
                [ Network Devices: 15-30+ Devices ]
                (Switch, Firewall, AP, NAS, Proxmox, iDRAC)
                                ▲
                                │ SNMP v2c/v3 (UDP 161) & ICMP
                                │
┌───────────────────────────────┴───────────────────────────────────┐
│  netra-poller (Go Daemon | Capability: CAP_NET_RAW)               │
│  ┌──────────────────────────┐  ┌───────────────────────────────┐  │
│  │ Fast Loop (Every 60s)    │  │ Slow Loop (Every 5-10 min)    │  │
│  │ - ICMP Worker Pool       │  │ - LLDP / CDP / LAG Scanner    │  │
│  │ - IF-MIB (64-bit HC)     │  │ - MAC (FDB) + ARP Scanner     │  │
│  │ - Anti-Spike Calculation │  │ - Tier 1 & Tier 2 Correlator  │  │
│  └────────────┬─────────────┘  └──────────────┬────────────────┘  │
└───────────────┼───────────────────────────────┼───────────────────┘
                │                               │
   (1) Fetch Targets via HTTP      (2) Batch Insert / Upsert     (3) Publish Events
   GET /api/internal/poller/targets             │                       │
                │                               ▼                       ▼
                │                   ┌──────────────────────┐  ┌─────────────────────┐
                │                   │ netra-db             │  │ netra-redis         │
                │                   │ PostgreSQL 17 +      │  │ Pub/Sub Channels:   │
                │                   │ TimescaleDB          │  │ - netra:telemetry   │
                │                   └──────────▲───────────┘  │ - netra:topology    │
                ▼                              │              └──────────┬──────────┘
┌──────────────────────────────────────────────┴─────────────────────────┴──────────┐
│  Laravel 11 Platform (netra-web, netra-queue, netra-reverb)                       │
│  - Internal Poller API (Auth: X-Netra-Poller-Token)                               │
│  - Redis Subscriber -> Broadcast Reverb & AlertEvaluator -> Queue                 │
│  - LINE Messaging API Service (Flex Push + Webhook Target Discovery)              │
└──────────────────────┬───────────────────────────────────────┬────────────────────┘
                       │ HTTPS + WebSocket (WSS)               │ HTTPS (Push / Reply)
                       ▼                                       ▼
┌─────────────────────────────────────────────┐  ┌──────────────────────────────────┐
│  Web Browser (Vue 3 + Vue Flow + ELK.js)    │  │  LINE Platform (Messaging API)   │
│  - Live Network Diagram & Audit Table       │  │  - NOC Group / IT Admin Flex Msg │
└─────────────────────────────────────────────┘  └──────────────────────────────────┘
```

### 4.2 Naming & Namespace Standards

* **Docker Services:** `netra-web`, `netra-reverb`, `netra-queue`, `netra-poller`, `netra-db`, `netra-redis`
* **Database Name:** `netra`
* **Redis Prefix:** `netra:`
* **Redis Pub/Sub Channels:**
  * `netra:telemetry` — ส่งสถานะอุปกรณ์และ Traffic % ล่าสุดทุก 60 วินาที
  * `netra:topology` — ส่งสัญญาณเมื่อมีการค้นพบลิงก์ใหม่ ลิงก์หาย หรือโครงสร้าง LAG เปลี่ยน
* **Internal Auth Header:** `X-Netra-Poller-Token` (Shared Secret กำหนดผ่าน `.env` สำหรับสื่อสารเฉพาะใน Docker Internal Network)

### 4.3 Security Boundary สำหรับ Credentials

> **ข้อกำหนดสำคัญ:** ห้ามให้ `netra-poller` อ่านคอลัมน์ที่เข้ารหัสด้วย `Crypt::encryptString()` จาก PostgreSQL มาถอดรหัสเอง เพื่อไม่ให้ Go Poller ผูกติดกับ `APP_KEY` ของ Laravel

* Laravel เข้ารหัสทั้ง SNMP Credentials (`devices.snmp_creds_enc`) และ LINE Messaging Credentials (`notification_channels.config_enc`) ด้วย `Crypt::encryptString()` ก่อนบันทึกลง DB
* เมื่อ Poller เริ่มทำงาน (และรีเฟรชทุก 2 นาที หรือเมื่อได้รับ Event `netra:config_reload`) Poller จะเรียก `GET http://netra-web/api/internal/poller/targets` พร้อมแนบ `X-Netra-Poller-Token` เพื่อรับรายชื่ออุปกรณ์และ Credential ที่ถอดรหัสแล้วมาเก็บใน RAM เท่านั้น

### 4.4 API & Event Contracts (JSON Schemas)

#### 1) Internal API: `GET /api/internal/poller/targets`

```json
{
  "poll_interval_sec": 60,
  "topology_interval_sec": 300,
  "targets": [
    {
      "id": 1,
      "name": "Cisco C1300-24XS",
      "ip_address": "10.0.1.200",
      "device_type": "switch",
      "snmp_version": "v2c",
      "snmp_port": 161,
      "snmp_credentials": {
        "community": "public_ro",
        "username": null,
        "auth_protocol": null,
        "auth_passphrase": null,
        "priv_protocol": null,
        "priv_passphrase": null
      }
    }
  ]
}
```

#### 2) Redis Pub/Sub: `netra:telemetry`

```json
{
  "timestamp": "2026-11-28T09:05:00Z",
  "devices": [
    { "id": 1, "status": "up", "latency_ms": 1.42 }
  ],
  "links": [
    {
      "id": 12,
      "status": "up",
      "speed_mbps": 10000,
      "in_bps": 420000000,
      "out_bps": 185000000,
      "util_pct": 4.2,
      "lag_member_active": 1,
      "lag_member_total": 1
    }
  ]
}
```

#### 3) Frontend API: `GET /api/topology` & `POST /api/topology/layout`

* `GET /api/topology` คืนค่า `summary` (ตัวเลขสถิติแถบบน), `nodes` (อุปกรณ์ + พิกัดจาก `topology_layouts` ถ้ามี), `edges` (ข้อมูล `topology_links` + ชื่อพอร์ต + ค่า Traffic ล่าสุด) และ `unplaced_devices`
* `POST /api/topology/layout` รับ Payload `{ "map_key": "default", "positions": [{ "device_id": 1, "pos_x": 420.5, "pos_y": 180.0 }] }` เพื่อ Upsert พิกัดให้ผู้ใช้งานทุกคนเห็นผังเดียวกัน

#### 4) LINE Webhook API: `POST /api/webhooks/line`

* ใช้รับ Webhook Event จาก LINE Platform (ตรวจสอบ Signature ผ่าน Header `X-Line-Signature` ด้วย HMAC-SHA256)
* รองรับการดึง `groupId` / `userId` อัตโนมัติเมื่อเชิญบอทเข้ากลุ่ม NOC หรือพิมพ์คำสั่ง `/netra-id` และส่งข้อความตอบกลับด้วย Reply API (ไม่เสียโควตา Push Message)

## 5. โครงสร้างโปรเจกต์ (Monorepo Structure)

```text
netra/
├── docker-compose.yml
├── .env.example
├── NETRA_PROJECT_SPEC.md
├── poller/                                 # Go Poller Daemon
│   ├── Dockerfile
│   ├── go.mod
│   ├── go.sum
│   ├── cmd/
│   │   └── poller/
│   │       └── main.go                     # Entrypoint, Scheduler (Fast/Slow Loop), Graceful Shutdown
│   └── internal/
│       ├── config/
│       │   └── loader.go                   # Fetch targets from Laravel Internal API
│       ├── ping/
│       │   └── icmp.go                     # Concurrent ICMP Worker Pool (pro-bing)
│       ├── snmp/
│       │   ├── client.go                   # gosnmp wrapper (v2c & v3, timeouts, retries)
│       │   ├── oids.go                     # Standard MIB OID constants
│       │   ├── system.go                   # sysDescr, sysObjectID, sysUpTime, sysName
│       │   ├── interfaces.go               # IF-MIB 64-bit counters & LAG discovery
│       │   ├── neighbors.go                # LLDP-MIB & CISCO-CDP-MIB parsers
│       │   └── fdb_arp.go                  # BRIDGE/Q-BRIDGE MAC Table & IP-MIB ARP Table
│       ├── correlator/
│       │   ├── engine.go                   # Tier 1 (Confirmed) + Tier 2 (Estimated) + LAG Grouping
│       │   └── metrics.go                  # Counter delta, reboot detection, utilization %
│       └── storage/
│           ├── postgres.go                 # pgxpool batch inserts & topology upserts
│           └── redis.go                    # Publish telemetry & topology change events
└── web/                                    # Laravel 11 + Inertia.js + Vue 3
    ├── Dockerfile
    ├── app/
    │   ├── Console/Commands/
    │   │   └── NetraListenTelemetry.php    # Subscribe Redis -> Broadcast Reverb & Alert Evaluator
    │   ├── Events/
    │   │   ├── TelemetryUpdated.php        # Broadcast channel: netra.topology
    │   │   └── TopologyChanged.php
    │   ├── Http/
    │   │   ├── Controllers/
    │   │   │   ├── DashboardController.php
    │   │   │   ├── TopologyController.php          # Index, Data, SaveLayout, Export
    │   │   │   ├── DeviceController.php            # CRUD Devices & Test SNMP Connection
    │   │   │   ├── PortMacController.php           # Searchable Port/MAC/ARP Table
    │   │   │   ├── AlertController.php             # Alerts List, Acknowledge, Resolve
    │   │   │   ├── NotificationChannelController.php # CRUD Channels & Send Test Message
    │   │   │   ├── Webhooks/
    │   │   │   │   └── LineWebhookController.php   # Verify X-Line-Signature & Capture groupId
    │   │   │   └── Internal/
    │   │   │       └── PollerTargetController.php
    │   │   └── Middleware/
    │   │       ├── VerifyPollerToken.php
    │   │       └── VerifyLineSignature.php
    │   ├── Jobs/
    │   │   ├── DispatchAlertNotificationsJob.php   # Aggregation Window & Channel Routing
    │   │   └── SendLineAlertJob.php                # Push Flex Message with X-Line-Retry-Key
    │   ├── Models/
    │   │   ├── Device.php
    │   │   ├── DeviceInterface.php
    │   │   ├── TopologyLink.php
    │   │   ├── TopologyLayout.php
    │   │   ├── MacArpEntry.php
    │   │   ├── Alert.php
    │   │   ├── NotificationChannel.php
    │   │   └── AlertDeliveryLog.php
    │   └── Services/
    │       ├── AlertEvaluator.php                  # Threshold, Flapping & Cooldown Logic
    │       ├── DeviceClassifier.php                # Infer device_type/vendor from sysDescr
    │       └── Notifications/
    │           ├── LineMessagingService.php        # LINE Push/Multicast/Reply API Client
    │           └── LineFlexBuilder.php             # Build NOC Alert & Summary Flex Bubbles
    ├── database/
    │   └── migrations/                             # PostgreSQL + TimescaleDB migrations
    └── resources/
        └── js/
            ├── Layouts/AppLayout.vue               # NOC Dark Mode Sidebar & Header
            ├── Pages/
            │   ├── Dashboard.vue
            │   ├── Topology/Index.vue              # Main Interactive Network Diagram Page
            │   ├── Devices/Index.vue               # Device Inventory & Add/Edit Modal
            │   ├── Network/PortMac.vue             # Port / MAC / ARP Lookup Table
            │   ├── Alerts/Index.vue                # Alerts History & Delivery Logs
            │   └── Settings/Notifications.vue      # LINE Messaging API & Channel Config UI
            └── Components/
                └── Topology/
                    ├── DeviceNode.vue              # Custom Vue Flow Device Card
                    ├── GroupClusterNode.vue        # Collapsible AP / IP Phone Group Node
                    ├── TrafficEdge.vue             # Custom Animated Edge with Port Labels & Speed
                    ├── TopologySummaryBar.vue      # Top KPI Counters (Devices, Links, Down, Unplaced)
                    ├── TopologyToolbar.vue         # Search, Filters, Dual View, Layout, Save, PNG
                    ├── LinkAuditTable.vue          # Tabular View "รายการสาย (ตรวจสอบ)"
                    ├── DeviceDetailDrawer.vue      # Slide-over Panel when clicking Node/Edge
                    └── useElkLayout.ts             # ELK.js Layered Auto-Layout Composable
```

## 6. การออกแบบฐานข้อมูล (PostgreSQL 17 + TimescaleDB)

ใช้ฐานข้อมูลเดียวสำหรับทั้งระบบ โดยเปิดใช้งาน Extension `timescaledb` สำหรับตาราง `interface_metrics`

```sql
CREATE EXTENSION IF NOT EXISTS timescaledb;

-- 1. ตารางอุปกรณ์เครือข่าย (ทั้ง Managed และ External ที่เจอจาก LLDP)
CREATE TABLE devices (
    id                  BIGSERIAL PRIMARY KEY,
    name                VARCHAR(120) NOT NULL,
    sys_name            VARCHAR(255),
    sys_descr           TEXT,
    sys_object_id       VARCHAR(120),
    ip_address          INET UNIQUE,
    mac_address         MACADDR,
    device_type         VARCHAR(40) NOT NULL DEFAULT 'unknown',
        -- switch, firewall, router, ap, server, nas, hypervisor, idrac, ip_phone, unknown
    vendor              VARCHAR(80),
    model               VARCHAR(120),
    is_managed          BOOLEAN NOT NULL DEFAULT TRUE,
    snmp_version        VARCHAR(10) DEFAULT 'v2c', -- v2c, v3, none (ICMP only)
    snmp_port           INT DEFAULT 161,
    snmp_creds_enc      TEXT,
    status              VARCHAR(20) NOT NULL DEFAULT 'unknown', -- up, down, warning, critical, unknown
    latency_ms          REAL,
    sys_uptime_ticks    BIGINT,
    last_polled_at      TIMESTAMPTZ,
    created_at          TIMESTAMPTZ DEFAULT NOW(),
    updated_at          TIMESTAMPTZ DEFAULT NOW()
);

-- 2. ตารางพอร์ตของอุปกรณ์ (เก็บ Cache ค่าล่าสุดเพื่อเรนเดอร์ผังได้ทันที)
CREATE TABLE device_interfaces (
    id                  BIGSERIAL PRIMARY KEY,
    device_id           BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    if_index            INT NOT NULL,
    if_name             VARCHAR(100) NOT NULL,
    if_alias            VARCHAR(255),
    if_type             INT,
    mac_address         MACADDR,
    speed_mbps          BIGINT DEFAULT 0,
    admin_status        SMALLINT DEFAULT 1, -- 1=up, 2=down
    oper_status         SMALLINT DEFAULT 2, -- 1=up, 2=down
    lag_master_if_index INT,
    is_uplink           BOOLEAN DEFAULT FALSE,
    last_in_octets      BIGINT,
    last_out_octets     BIGINT,
    last_in_errors      BIGINT,
    last_out_errors     BIGINT,
    last_in_bps         BIGINT DEFAULT 0,
    last_out_bps        BIGINT DEFAULT 0,
    last_util_pct       REAL DEFAULT 0,
    last_polled_at      TIMESTAMPTZ,
    UNIQUE (device_id, if_index)
);

CREATE INDEX idx_device_interfaces_device ON device_interfaces(device_id);

-- 3. ตารางสายเชื่อมต่อบนผัง (Topology Edges)
CREATE TABLE topology_links (
    id                  BIGSERIAL PRIMARY KEY,
    canonical_key       VARCHAR(255) NOT NULL UNIQUE, -- ใช้กันสายซ้ำ A->B และ B->A
    src_device_id       BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    src_interface_id    BIGINT REFERENCES device_interfaces(id) ON DELETE SET NULL,
    dst_device_id       BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    dst_interface_id    BIGINT REFERENCES device_interfaces(id) ON DELETE SET NULL,
    discovery_protocol  VARCHAR(20) NOT NULL, -- lldp, cdp, mac_arp, manual
    confidence          VARCHAR(20) NOT NULL, -- confirmed (เส้นทึบ), estimated (เส้นประ)
    is_lag              BOOLEAN DEFAULT FALSE,
    lag_member_total    SMALLINT DEFAULT 1,
    lag_member_active   SMALLINT DEFAULT 1,
    speed_mbps          BIGINT DEFAULT 0,
    status              VARCHAR(20) NOT NULL DEFAULT 'up',
        -- up, high_util, down, lag_partial, stale
    missed_polls        SMALLINT DEFAULT 0,
    last_seen_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    created_at          TIMESTAMPTZ DEFAULT NOW(),
    updated_at          TIMESTAMPTZ DEFAULT NOW()
);

-- 4. ตารางบันทึกพิกัดการจัดวางผัง (Shared Layout Persistence)
CREATE TABLE topology_layouts (
    id                  BIGSERIAL PRIMARY KEY,
    map_key             VARCHAR(60) NOT NULL DEFAULT 'default',
    device_id           BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    pos_x               DOUBLE PRECISION NOT NULL,
    pos_y               DOUBLE PRECISION NOT NULL,
    is_locked           BOOLEAN DEFAULT FALSE,
    updated_by          BIGINT,
    updated_at          TIMESTAMPTZ DEFAULT NOW(),
    UNIQUE (map_key, device_id)
);

-- 5. ตาราง MAC / ARP ล่าสุด
CREATE TABLE mac_arp_entries (
    id                  BIGSERIAL PRIMARY KEY,
    switch_id           BIGINT NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    interface_id        BIGINT REFERENCES device_interfaces(id) ON DELETE CASCADE,
    vlan_id             INT,
    mac_address         MACADDR NOT NULL,
    ip_address          INET,
    vendor_oui          VARCHAR(100),
    last_seen_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (switch_id, interface_id, mac_address)
);

CREATE INDEX idx_mac_arp_mac ON mac_arp_entries(mac_address);
CREATE INDEX idx_mac_arp_ip ON mac_arp_entries(ip_address);

-- 6. ตาราง Time-Series Traffic & Error Metrics (TimescaleDB Hypertable)
CREATE TABLE interface_metrics (
    time                TIMESTAMPTZ NOT NULL,
    interface_id        BIGINT NOT NULL,
    device_id           BIGINT NOT NULL,
    in_bps              BIGINT NOT NULL DEFAULT 0,
    out_bps             BIGINT NOT NULL DEFAULT 0,
    util_pct            REAL NOT NULL DEFAULT 0,
    in_errors_delta     INT NOT NULL DEFAULT 0,
    out_errors_delta    INT NOT NULL DEFAULT 0,
    oper_status         SMALLINT NOT NULL,
    PRIMARY KEY (interface_id, time)
);

SELECT create_hypertable('interface_metrics', 'time');

ALTER TABLE interface_metrics SET (
    timescaledb.compress,
    timescaledb.compress_segmentby = 'interface_id'
);
SELECT add_compression_policy('interface_metrics', INTERVAL '7 days');
SELECT add_retention_policy('interface_metrics', INTERVAL '90 days');

-- 7. ตารางการแจ้งเตือน (Alerts)
CREATE TABLE alerts (
    id                  BIGSERIAL PRIMARY KEY,
    fingerprint         VARCHAR(160) NOT NULL, -- เช่น device_down:12 หรือ link_down:45 ใช้กันซ้ำ
    device_id           BIGINT REFERENCES devices(id) ON DELETE CASCADE,
    link_id             BIGINT REFERENCES topology_links(id) ON DELETE CASCADE,
    severity            VARCHAR(20) NOT NULL, -- info, warning, critical
    rule_type           VARCHAR(50) NOT NULL, -- device_down, link_down, high_util, lag_degraded, port_errors
    message             TEXT NOT NULL,
    metadata            JSONB,                -- เก็บรายละเอียดพอร์ต, ค่า util_pct, latency ตอนเกิดเหตุ
    status              VARCHAR(20) NOT NULL DEFAULT 'open', -- open, acknowledged, resolved
    triggered_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    last_notified_at    TIMESTAMPTZ,
    acknowledged_at     TIMESTAMPTZ,
    acknowledged_by     BIGINT,
    resolved_at         TIMESTAMPTZ
);

CREATE INDEX idx_alerts_status_triggered ON alerts(status, triggered_at DESC);
CREATE INDEX idx_alerts_fingerprint_status ON alerts(fingerprint, status);

-- 8. ตารางช่องทางการแจ้งเตือน (LINE Messaging API / Webhook / Email)
CREATE TABLE notification_channels (
    id                  BIGSERIAL PRIMARY KEY,
    name                VARCHAR(120) NOT NULL,        -- เช่น "NOC IT Group (LINE)"
    driver              VARCHAR(30) NOT NULL,         -- line_messaging, webhook, email
    config_enc          TEXT NOT NULL,                -- เข้ารหัส JSON: channel_access_token, channel_secret, target_ids[]
    severities          JSONB NOT NULL DEFAULT '["critical","warning"]',
    notify_on_resolved  BOOLEAN NOT NULL DEFAULT TRUE,
    cooldown_minutes    INT NOT NULL DEFAULT 15,      -- ไม่ส่งซ้ำเหตุเดิมภายใน 15 นาที
    quiet_hours_start   TIME,                         -- เช่น 22:00 (ใช้กับ warning, critical ส่ง 24/7)
    quiet_hours_end     TIME,                         -- เช่น 07:00
    bypass_quiet_for_critical BOOLEAN NOT NULL DEFAULT TRUE,
    is_active           BOOLEAN NOT NULL DEFAULT TRUE,
    created_at          TIMESTAMPTZ DEFAULT NOW(),
    updated_at          TIMESTAMPTZ DEFAULT NOW()
);

-- 9. ตารางประวัติการส่งแจ้งเตือน (Delivery Logs & LINE Quota Audit)
CREATE TABLE alert_delivery_logs (
    id                  BIGSERIAL PRIMARY KEY,
    alert_id            BIGINT REFERENCES alerts(id) ON DELETE SET NULL,
    channel_id          BIGINT NOT NULL REFERENCES notification_channels(id) ON DELETE CASCADE,
    event_type          VARCHAR(20) NOT NULL,         -- triggered, resolved, summary, test
    target_id           VARCHAR(120),                 -- LINE groupId / userId
    retry_key           UUID NOT NULL,                -- ส่งใน Header X-Line-Retry-Key กันส่งเบิ้ล
    status              VARCHAR(20) NOT NULL,         -- sent, failed, skipped_cooldown, skipped_quiet
    http_status         INT,
    provider_request_id VARCHAR(120),                 -- X-Line-Request-Id สำหรับ Debug
    error_message       TEXT,
    sent_at             TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_delivery_logs_channel_sent ON alert_delivery_logs(channel_id, sent_at DESC);
```

## 7. อัลกอริทึมหลักและสเปก SNMP (Core Poller & Topology Engine)

### 7.1 รายการ SNMP OIDs ที่ใช้

* **System Info (`SNMPv2-MIB`):**
  * `sysDescr`: `.1.3.6.1.2.1.1.1.0`
  * `sysObjectID`: `.1.3.6.1.2.1.1.2.0`
  * `sysUpTime`: `.1.3.6.1.2.1.1.3.0`
  * `sysName`: `.1.3.6.1.2.1.1.5.0`
* **Interface & 64-bit Traffic (`IF-MIB`):**
  * `ifType`: `.1.3.6.1.2.1.2.2.1.3`
  * `ifPhysAddress`: `.1.3.6.1.2.1.2.2.1.6`
  * `ifAdminStatus`: `.1.3.6.1.2.1.2.2.1.7`
  * `ifOperStatus`: `.1.3.6.1.2.1.2.2.1.8`
  * `ifInErrors`: `.1.3.6.1.2.1.2.2.1.14` / `ifOutErrors`: `.1.3.6.1.2.1.2.2.1.20`
  * `ifName`: `.1.3.6.1.2.1.31.1.1.1.1`
  * `ifHCInOctets` (64-bit): `.1.3.6.1.2.1.31.1.1.1.6`
  * `ifHCOutOctets` (64-bit): `.1.3.6.1.2.1.31.1.1.1.10`
  * `ifHighSpeed` (Mbps): `.1.3.6.1.2.1.31.1.1.1.15`
  * `ifAlias`: `.1.3.6.1.2.1.31.1.1.1.18`
* **Link Aggregation (`IEEE8023-LAG-MIB`):**
  * `dot3adAggPortAttachedAggID`: `.1.2.840.10006.300.43.1.2.1.1.13`
* **Layer 2 Neighbors:**
  * `LLDP-MIB`: `lldpLocPortTable` (`.1.0.8802.1.1.2.1.3.7`), `lldpRemTable` (`.1.0.8802.1.1.2.1.4.1`)
  * `CISCO-CDP-MIB`: `cdpCacheTable` (`.1.3.6.1.4.1.9.9.23.1.2.1`)
* **MAC Forwarding & ARP Tables:**
  * `BRIDGE-MIB`: `dot1dBasePortIfIndex` (`.1.3.6.1.2.1.17.1.4.1.2`), `dot1dTpFdbPort` (`.1.3.6.1.2.1.17.4.3.1.2`)
  * `Q-BRIDGE-MIB`: `dot1qTpFdbPort` (`.1.3.6.1.2.1.17.7.1.2.2.1.2`)
  * `IP-MIB` (ARP): `ipNetToMediaPhysAddress` (`.1.3.6.1.2.1.4.22.1.2`), `ipNetToPhysicalPhysAddress` (`.1.3.6.1.2.1.4.35.1.4`)

### 7.2 สูตรคำนวณทราฟฟิกและเงื่อนไขป้องกันค่าเพี้ยน (Anti-Spike Guard)

1. **ตรวจสอบการรีบูต:** หาก `current_sys_uptime_ticks < previous_sys_uptime_ticks` หรือ `current_octets < previous_octets` ให้ข้ามการคำนวณ Delta ในรอบนั้น และบันทึกค่าปัจจุบันเป็น Baseline ใหม่แทน
2. **คำนวณ Bandwidth (bps) และ Utilization (%):**
   $$\text{in\_bps} = \frac{(\text{in\_octets}_t - \text{in\_octets}_{t-1}) \times 8}{\Delta t}$$
   $$\text{out\_bps} = \frac{(\text{out\_octets}_t - \text{out\_octets}_{t-1}) \times 8}{\Delta t}$$
   $$\text{util\_pct} = \min\left(100,\; \frac{\max(\text{in\_bps}, \text{out\_bps})}{\text{speed\_mbps} \times 10^6} \times 100\right)$$
   *(หาก `speed_mbps == 0` ให้ตั้งค่า `util_pct = 0`)*

### 7.3 อัลกอริทึมสร้างความสัมพันธ์ของสายแบบ 2 ระดับ (Tiered Correlation Engine)

1. **Tier 1 — Confirmed Links (เส้นทึบ) จาก LLDP / CDP:**
   * จับคู่ Neighbor กับตาราง `devices` ตามลำดับความแม่นยำ: `Mgmt IP` $\rightarrow$ `Chassis MAC` $\rightarrow$ `sysName` (Normalized lowercase, ตัด domain suffix)
   * หากไม่พบอุปกรณ์ปลายทางในระบบ ให้สร้าง Virtual Device (`is_managed = FALSE`) เพื่อให้แสดงในโหมด `อุปกรณ์นอกระบบ (LLDP)`
   * **Deduplication:** สร้าง `canonical_key` โดยเรียง `min(deviceA:ifA, deviceB:ifB)` เสมอ เพื่อป้องกันการวาดเส้นซ้อนกัน 2 เส้น
2. **LAG / Port-Channel Grouping:**
   * รวมสายที่แชร์ `lag_master_if_index` เดียวกันระหว่างอุปกรณ์คู่เดิม ให้แสดงเป็นลิงก์เดียวบนแผนผังพร้อมป้ายกำกับ เช่น `20G x2` หรือ `2G x2`
   * คำนวณสถานะ: หาก `lag_member_active == 0` $\rightarrow$ `down`, หาก $0 < \text{lag\_member\_active} < \text{lag\_member\_total}$ $\rightarrow$ `lag_partial`
3. **Tier 2 — Estimated Links (เส้นประ) จาก MAC + ARP:**
   * รวม ARP Table จาก Gateway/Core Switch เพื่อจับคู่ `MAC` $\leftrightarrow$ `IP`
   * **กฎคัดกรองพอร์ต Uplink (Critical Rule):**
     * ข้ามพอร์ตที่ถูกยืนยันว่าเป็น Switch-to-Switch Uplink ใน Tier 1
     * ข้ามพอร์ตที่มี MAC Address มากกว่าเกณฑ์ (เช่น $> 20$ MACs) ยกเว้นปลายทางเป็น Hypervisor (Proxmox/ESXi)
     * หากเจอ MAC ของอุปกรณ์ปลายทาง (เช่น NAS, Server, iDRAC) ปรากฏบนหลายสวิตช์ ให้เลือกพอร์ตสวิตช์ที่มีจำนวน MAC บนพอร์ตนั้น **น้อยที่สุด** (Access Port ที่อยู่ใกล้ปลายทางมากที่สุด)
   * บันทึกลิงก์ด้วย `discovery_protocol = 'mac_arp'` และ `confidence = 'estimated'`
4. **Stale Link & Unplaced Device Handling:**
   * ลิงก์ที่ไม่ถูกค้นพบซ้ำเกิน 3 รอบ Slow Loop (`missed_polls >= 3`) ให้เปลี่ยนสถานะเป็น `stale` (ไม่พบเพื่อนบ้านแล้ว) แทนการลบทิ้งทันที เพื่อให้ตรวจสอบย้อนหลังได้
   * อุปกรณ์ที่ Ping เจอแต่ไม่พบลิงก์ในทั้ง Tier 1 และ Tier 2 ให้จัดอยู่ในกลุ่ม `ยังไม่ทราบตำแหน่ง` (Unplaced)

## 8. การออกแบบ UI/UX และสเปกหน้า Network Diagram (Vue Flow)

### 8.1 โทนสีมาตรฐาน (NOC Dark Mode Theme)

* **Canvas Background:** `#0B0F17` (`bg-slate-950`) พร้อม Dot Grid สี `#1E293B`
* **Node Card Background:** `#111827` (`bg-slate-900`) ขอบ `#1F2937` (`border-slate-800`)
* **รหัสสีสถานะสายและอุปกรณ์ (Status Legend):**

| สถานะ | สี (Tailwind / Hex) | รูปแบบเส้นบน Vue Flow | เงื่อนไข |
| :--- | :--- | :--- | :--- |
| **ปกติ (Up)** | Emerald (`#10B981`) | เส้นทึบ + จุดวิ่งเมื่อมี Traffic | `oper_status = up`, $\text{util\_pct} < 70\%$, ไม่มี Error |
| **ใช้งานหนัก / มี Error** | Amber (`#F59E0B`) | เส้นทึบ + จุดวิ่งเร็วขึ้น | $\text{util\_pct} \ge 70\%$ หรือ $\text{errors\_delta} > 0$ |
| **สายหลุด / อุปกรณ์ดับ** | Rose (`#EF4444`) | เส้นประสั้น / ขอบโหนดสีแดง | `oper_status = down` หรือ ICMP Ping Fail |
| **บางเส้นใน LAG หลุด** | Orange (`#F97316`) | เส้นประยาวสลับทึบ | `is_lag = true` และ $0 < \text{active} < \text{total}$ |
| **ตำแหน่งโดยประมาณ** | Slate/Amber (`#94A3B8`) | เส้นประ (`stroke-dasharray: 6 4`) | `confidence = 'estimated'` (จาก MAC+ARP) |
| **ไม่พบเพื่อนบ้านแล้ว** | Muted Gray (`#64748B`) | เส้นจุด (`stroke-dasharray: 2 4`) | `status = 'stale'` (`missed_polls >= 3`) |

* **ความหนาของเส้นตามความเร็วลิงก์ (Speed-based Stroke Width):**
  * $\ge 20\text{ Gbps}$: `4.5px`
  * $10\text{ Gbps}$: `3.5px`
  * $2\text{–}5\text{ Gbps}$: `2.5px`
  * $\le 1\text{ Gbps}$: `1.75px`

### 8.2 ฟีเจอร์หลักบนหน้า `Topology/Index.vue`

1. **Top Status Summary Bar:** แสดงตัวเลข KPI สดทันที: `อุปกรณ์ทั้งหมด`, `ลิงก์ (Uplink)`, `สายหลุด`, `ลิงก์มีปัญหา`, `อุปกรณ์ดับ/วิกฤต`, `ยังไม่ทราบตำแหน่ง`, `ตำแหน่งโดยประมาณ` และเวลาอัปเดตล่าสุด
2. **Filter & Control Toolbar:**
   * ช่องค้นหาอุปกรณ์ / IP (เมื่อเลือกจะ Pan & Zoom ไปยังโหนดนั้นพร้อม Highlight)
   * Checkbox Toggle: `เซิร์ฟเวอร์/อุปกรณ์ปลายทาง`, `อุปกรณ์นอกระบบ (LLDP)`, `ชื่อพอร์ต`, `แสดง Traffic ไหล`, `รวม IP Phone/AP เป็นกลุ่ม`
   * Dual View Switcher: สลับระหว่าง **`แผนผัง`** กับ **`รายการสาย (ตรวจสอบ)`** (`LinkAuditTable.vue`)
   * Canvas Controls: Zoom In/Out, `พอดีจอ (Fit View)`, `จัดเรียงใหม่ (ELK Auto-Layout)`, `บันทึกตำแหน่ง (Save Shared Layout)`, และ `Export PNG`
   * Auto-Refresh Indicator (อัปเดตอัตโนมัติทุก 1 นาทีผ่าน WebSocket พร้อมปุ่ม Manual Refresh)
3. **Interactive Details (`DeviceDetailDrawer.vue`):**
   * คลิกที่ **Node** $\rightarrow$ เปิด Slide-over Drawer แสดงข้อมูลอุปกรณ์, Uptime, Latency, รายการพอร์ตทั้งหมดพร้อมสถานะ Up/Down และกราฟ Traffic ย้อนหลัง
   * คลิกที่ **Edge** $\rightarrow$ แสดงรายละเอียดพอร์ตต้นทาง-ปลายทาง, โปรโตคอลที่ค้นพบ, สมาชิก LAG, ค่า In/Out bps และกราฟ Utilization ย้อนหลัง

## 9. ระบบแจ้งเตือนและโมดูล LINE Messaging API (Alerting & Production Gotchas)

### 9.1 เกณฑ์การแจ้งเตือนเริ่มต้น (Default Alert Rules)

* **Device Down (Critical):** ICMP Ping ล้มเหลวติดต่อกัน 2 รอบ (2 นาที) เพื่อลด False Positive จาก Packet Drop ชั่วคราว
* **Uplink / Critical Link Down (Critical):** ลิงก์ที่ `is_uplink = true` เปลี่ยนสถานะจาก `up` เป็น `down`
* **LAG Degraded (Warning):** ลิงก์แบบ LAG มีสมาชิกหลุดอย่างน้อย 1 เส้น
* **High Utilization (Warning):** พอร์ตมีการใช้งาน $\ge 70\%$ ต่อเนื่อง 3 รอบ (3 นาที)
* **Port Errors Spike (Warning):** $\text{in\_errors\_delta} + \text{out\_errors\_delta} > 10$ ภายใน 1 นาที
* **Auto-Resolved Notification:** เมื่ออุปกรณ์หรือลิงก์กลับสู่สถานะ `up` ต่อเนื่อง 2 รอบ ให้เปลี่ยนสถานะ Alert เป็น `resolved` และส่งข้อความยืนยันการกลับมาทำงานปกติพร้อมระยะเวลาที่ล่ม (Downtime Duration)

### 9.2 สเปกโมดูลแจ้งเตือนผ่าน LINE Messaging API

เนื่องจาก LINE Notify ยุติการให้บริการแล้ว ระบบ **Netra** จะเชื่อมต่อกับ **LINE Messaging API (LINE Official Account)** โดยตรงผ่าน Laravel Queue Worker (`netra-queue`)

#### 1) API Endpoints และข้อกำหนดทางเทคนิค
* **Push Message (สำหรับ Group ID / Room ID / Single User ID):**
  * `POST https://api.line.me/v2/bot/message/push`
  * *ข้อควรระวัง:* Endpoint `multicast` รองรับเฉพาะ `userId` เท่านั้น **ไม่รองรับ `groupId`** ดังนั้นหากมีหลายกลุ่ม NOC ให้วนยิง Push Message แยกตามแต่ละ `groupId`
* **Reply Message (สำหรับ Webhook ตอบกลับคำสั่งในกลุ่ม — ไม่เสียโควตา Push):**
  * `POST https://api.line.me/v2/bot/message/reply`
* **Required Headers:**
  * `Authorization: Bearer {CHANNEL_ACCESS_TOKEN}`
  * `Content-Type: application/json`
  * `X-Line-Retry-Key: {UUIDv4}` *(สำคัญมาก: ใช้ค่า `alert_delivery_logs.retry_key` เพื่อป้องกันการส่งข้อความซ้ำเมื่อ Queue ทำ Retry จาก Network Timeout)*
* **HTTP Retry Policy:** ทำ Exponential Backoff (`10s`, `30s`, `60s`) เฉพาะกรณี HTTP `429` (Rate Limit), `5xx` หรือ Connection Timeout; ห้าม Retry กรณี `400`/`401`/`403` แต่ให้บันทึก `error_message` ลง `alert_delivery_logs` ทันที

#### 2) ระบบช่วยดึง Group ID อัตโนมัติ (LINE Webhook Target Discovery)
เพื่อแก้ปัญหาความยุ่งยากในการหา `groupId` ของ LINE Group ให้สร้าง Endpoint `POST /api/webhooks/line` พร้อม Middleware `VerifyLineSignature`:
1. ตรวจสอบความถูกต้องของ Request ด้วย:
   $$\text{signature} = \text{Base64}\Big(\text{HMAC-SHA256}(\text{raw\_body},\; \text{CHANNEL\_SECRET})\Big)$$
   เทียบกับ Header `X-Line-Signature` ด้วย `hash_equals()`
2. เมื่อผู้ดูแลระบบเชิญ LINE Bot เข้ากลุ่ม NOC (`event.type === 'join'`) หรือพิมพ์ข้อความ `/netra-id` ในกลุ่ม บอทจะตอบกลับผ่าน Reply API ด้วย `Group ID` (เช่น `Cxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx`) และบันทึกเป็น Pending Target ไว้ใน Cache เพื่อให้ Admin กดเลือกเพิ่มเข้าช่องทางแจ้งเตือนในหน้า `Settings/Notifications.vue` ได้ในคลิกเดียว

#### 3) โครงสร้างข้อความแบบ LINE Flex Message (`LineFlexBuilder.php`)
ส่งแจ้งเตือนเป็นการ์ด **Flex Message (Bubble)** เพื่อให้ทีม IT แยกความรุนแรงได้ทันทีในเสี้ยววินาที พร้อมปุ่มลิงก์เปิดหน้าผังเครือข่ายไปยังจุดที่เกิดปัญหาโดยตรง

* **สีแถบหัวการ์ด (Header Accent):**
  * `critical`: `#EF4444` (แดง) — หัวข้อ `🚨 CRITICAL ALERT`
  * `warning`: `#F59E0B` (เหลืองส้ม) — หัวข้อ `⚠️ WARNING ALERT`
  * `resolved`: `#10B981` (เขียว) — หัวข้อ `✅ RESOLVED`
* **ตัวอย่าง JSON Payload (LINE Push Flex Message):**

```json
{
  "to": "Cxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "messages": [
    {
      "type": "flex",
      "altText": "[CRITICAL] สายหลุด: Cisco C1300-24XS (Te1/0/2 <-> DELL X1026P)",
      "contents": {
        "type": "bubble",
        "size": "mega",
        "header": {
          "type": "box",
          "layout": "vertical",
          "backgroundColor": "#EF4444",
          "paddingAll": "14px",
          "contents": [
            {
              "type": "text",
              "text": "🚨 NETRA CRITICAL ALERT",
              "color": "#FFFFFF",
              "weight": "bold",
              "size": "sm"
            },
            {
              "type": "text",
              "text": "Uplink Link Down (สายหลุด)",
              "color": "#FEE2E2",
              "size": "xs",
              "margin": "xs"
            }
          ]
        },
        "body": {
          "type": "box",
          "layout": "vertical",
          "spacing": "sm",
          "paddingAll": "16px",
          "contents": [
            {
              "type": "text",
              "text": "Cisco C1300-24XS",
              "weight": "bold",
              "size": "lg",
              "color": "#111827"
            },
            {
              "type": "box",
              "layout": "baseline",
              "spacing": "sm",
              "contents": [
                { "type": "text", "text": "IP Address", "color": "#6B7280", "size": "xs", "flex": 3 },
                { "type": "text", "text": "10.0.1.200", "color": "#111827", "size": "xs", "flex": 5, "weight": "bold" }
              ]
            },
            {
              "type": "box",
              "layout": "baseline",
              "spacing": "sm",
              "contents": [
                { "type": "text", "text": "Link / Port", "color": "#6B7280", "size": "xs", "flex": 3 },
                { "type": "text", "text": "Te1/0/2 ↔ gi1/0/23 (DELL X1026P)", "color": "#111827", "size": "xs", "flex": 5, "wrap": true }
              ]
            },
            {
              "type": "box",
              "layout": "baseline",
              "spacing": "sm",
              "contents": [
                { "type": "text", "text": "Speed", "color": "#6B7280", "size": "xs", "flex": 3 },
                { "type": "text", "text": "10 Gbps (Uplink)", "color": "#DC2626", "size": "xs", "flex": 5, "weight": "bold" }
              ]
            },
            {
              "type": "box",
              "layout": "baseline",
              "spacing": "sm",
              "contents": [
                { "type": "text", "text": "เวลาเกิดเหตุ", "color": "#6B7280", "size": "xs", "flex": 3 },
                { "type": "text", "text": "28/11/2026 10:15:02 (+07)", "color": "#111827", "size": "xs", "flex": 5 }
              ]
            }
          ]
        },
        "footer": {
          "type": "box",
          "layout": "vertical",
          "paddingAll": "12px",
          "contents": [
            {
              "type": "button",
              "style": "primary",
              "color": "#0F172A",
              "height": "sm",
              "action": {
                "type": "uri",
                "label": "เปิดดูบน Netra Diagram",
                "uri": "https://netra.example.local/topology?focus_device=1"
              }
            }
          ]
        }
      }
    }
  ]
}
```

#### 4) กลไกประหยัดโควตาและป้องกัน Alert Storm (Quota & Anti-Spam Guard)
เนื่องจาก LINE Official Account มีการจำกัดจำนวน Push Message ต่อเดือน ระบบต้องบังคับใช้กลไกต่อไปนี้:
1. **Alert Aggregation Window (15–30 วินาที):** หากเกิด Alert หลายรายการพร้อมกันในช่วงเวลาสั้นๆ (เช่น Core Switch ดับแล้วทำให้อุปกรณ์ปลายทาง 10 ตัวดับพร้อมกัน) `DispatchAlertNotificationsJob` จะรวบทั้งหมดเป็น **Summary Flex Message เพียง 1 ข้อความ** (เช่น `🚨 พบเหตุขัดข้องพร้อมกัน 11 รายการ — แนะนำตรวจสอบ Core Switch เป็นอันดับแรก`) เพื่อลดการใช้โควตาและไม่สแปมกลุ่ม
2. **Per-Fingerprint Cooldown:** เก็บ Key `netra:alert_cd:{channel_id}:{fingerprint}` ใน Redis ตามค่า `cooldown_minutes` (ค่าเริ่มต้น 15 นาที) เพื่อไม่ส่งข้อความซ้ำสำหรับปัญหาเดิมที่ยังไม่ถูกแก้ไข
3. **Quiet Hours Routing:** หากอยู่ในช่วง Quiet Hours (เช่น `22:00 – 07:00`) ให้ข้ามการส่งระดับ `warning` (บันทึกสถานะ `skipped_quiet` ใน `alert_delivery_logs`) แต่ยังคงส่งระดับ `critical` ทันทีเมื่อเปิด `bypass_quiet_for_critical = true`
4. **Quota Visibility UI:** หน้า `Settings/Notifications.vue` แสดงตัวนับจำนวนข้อความ LINE Push ที่ส่งไปแล้วในเดือนปัจจุบัน (คำนวณจาก `alert_delivery_logs`) และปุ่ม **"ส่งข้อความทดสอบ (Test LINE Flex)"** สำหรับตรวจสอบ Token และ `groupId`

### 9.3 Production Gotchas ที่ต้องป้องกันตั้งแต่โค้ดแรก

1. **Docker ICMP Permission:** Container `netra-poller` ต้องระบุ `cap_add: [NET_RAW]` ใน `docker-compose.yml` เพื่อให้ส่ง ICMP Ping ได้โดยไม่ต้องรันแบบ privileged เต็มรูปแบบ
2. **SNMP Timeout & Concurrency Limit:** ตั้ง SNMP Timeout ที่ `2s`, Retries `2`, และจำกัด Worker Pool ที่ 10–15 Goroutines เพื่อไม่ให้ยิง UDP flood ใส่ Management CPU ของสวิตช์รุ่นเล็ก
3. **Live Patching without Layout Jump:** บน Vue Flow เมื่อได้รับ WebSocket event `TelemetryUpdated` ต้องอัปเดตเฉพาะค่าภายใน `node.data` และ `edge.data` ห้าม replace array ของ nodes/edges ทั้งก้อน เพื่อไม่ให้แผนผังกระตุกหรือหลุดจากตำแหน่งที่ผู้ใช้กำลังลาก
4. **HTTPS Requirement สำหรับ LINE Webhook:** หากต้องการใช้ฟีเจอร์ Webhook ดึง `groupId` อัตโนมัติ ต้องเปิด URL แบบ HTTPS (เช่น ผ่าน Reverse Proxy / Cloudflare Tunnel) แต่หากใช้งานเฉพาะภายในวง LAN ที่ไม่เปิดออกเน็ต ระบบยังสามารถกรอก `groupId`/`userId` ด้วยมือเพื่อยิง Outbound Push Message ไปยัง `api.line.me` ได้ทันที

## 10. แผนการพัฒนาแบบแบ่งเฟส (Implementation Roadmap)

### Phase 1: Infrastructure, Inventory & Core Poller (สัปดาห์ที่ 1–2)

* **งานที่ต้องทำ:**
  * สร้างโครงสร้าง Monorepo (`web/`, `poller/`, `docker-compose.yml`) พร้อม PostgreSQL 17 + TimescaleDB และ Redis
  * สร้าง Laravel Migrations ทั้ง 9 ตาราง + Seed ผู้ใช้งาน Admin + ระบบ Login
  * พัฒนา CRUD หน้าจัดการอุปกรณ์ (`Devices/Index.vue`) พร้อมเข้ารหัส SNMP v2c/v3 และปุ่ม Test SNMP Connection
  * สร้าง Internal API `GET /api/internal/poller/targets` พร้อม Middleware ตรวจ `X-Netra-Poller-Token`
  * พัฒนา Go Poller (Fast Loop): ICMP Worker Pool + `IF-MIB` 64-bit Counter + Anti-Spike + Batch Insert ลง TimescaleDB
* **Acceptance Criteria:** เพิ่มสวิตช์/อุปกรณ์จริงเข้าเว็บได้, Poller ดึงสถานะ Up/Down, Latency และ Traffic % ทุก 60 วินาทีลง DB สำเร็จโดยไม่ Error

### Phase 2: Auto-Topology Engine & Interactive Vue Flow MVP (สัปดาห์ที่ 3–5)

* **งานที่ต้องทำ:**
  * พัฒนา Go Poller (Slow Loop): LLDP/CDP Scanner, LAG Grouping, MAC/ARP Scanner และ Tier 1 / Tier 2 Correlator
  * สร้าง `TopologyController` สำหรับคืนค่ากราฟและบันทึกพิกัดลง `topology_layouts`
  * พัฒนาหน้า `Topology/Index.vue` ด้วย Vue Flow (`DeviceNode.vue`, `TrafficEdge.vue`, `GroupClusterNode.vue`)
  * เชื่อมต่อ `ELK.js` สำหรับปุ่ม `จัดเรียงใหม่`, ปุ่ม `บันทึกตำแหน่ง` และปุ่ม `Export PNG`
  * ทำ Filter Bar (ค้นหา, ซ่อน/แสดง Endpoint, LLDP External, ชื่อพอร์ต, รวมกลุ่ม AP/IP Phone)
* **Acceptance Criteria:** ระบบวาดผังเครือข่ายจากอุปกรณ์จริง 15–30 ตัวได้อัตโนมัติ แยกเส้นทึบ/เส้นประและขนาดเส้นตามความเร็วพอร์ตได้ถูกต้อง ลากจัดวางและบันทึกตำแหน่งแชร์ให้ผู้ใช้คนอื่นเห็นตรงกันได้

### Phase 3: Real-time Telemetry, Audit Views & LINE Messaging Alerting (สัปดาห์ที่ 6–7)

* **งานที่ต้องทำ:**
  * ตั้งค่า Laravel Reverb + Artisan Command `netra:listen-telemetry` เพื่อ Subscribe Redis แล้ว Broadcast ขึ้นหน้า Vue Flow แบบ Real-time
  * เพิ่มแอนิเมชันจุดวิ่งตามความเร็ว Traffic บน `TrafficEdge.vue`
  * สร้างมุมมอง `รายการสาย (ตรวจสอบ)` (`LinkAuditTable.vue`) และหน้า `เครือข่าย: พอร์ต / MAC` (`Network/PortMac.vue`)
  * พัฒนา `DeviceDetailDrawer.vue` พร้อมกราฟประวัติ Traffic ย้อนหลัง (Query จาก TimescaleDB)
  * พัฒนา `AlertEvaluator`, `LineMessagingService`, `LineFlexBuilder`, `LineWebhookController`, Queue Jobs (พร้อม Aggregation & Cooldown) และหน้า `Alerts/Index.vue` + `Settings/Notifications.vue`
* **Acceptance Criteria:**
  * เมื่อถอดสายหรือ Traffic พุ่งเกิน 70% สีสายบนผังเปลี่ยนเองภายใน 60 วินาทีโดยไม่ต้องรีเฟรชหน้าเว็บ
  * ระบบส่ง Flex Message เข้ากลุ่ม LINE NOC ได้ถูกต้องทั้งตอนเกิดเหตุ (`critical`/`warning`) ตอนรวบเหตุขัดข้องหลายจุดพร้อมกัน (`summary`) และตอนระบบกลับมาปกติ (`resolved`)
  * กดปุ่ม Test LINE ในหน้า Settings แล้วได้รับข้อความจริง และมีประวัติการส่งพร้อมสถิติการใช้โควตาบันทึกครบใน `alert_delivery_logs`

### Phase 4: Enterprise Expansion (Future Roadmap)

* **Capacity & Headroom Forecasting:** วิเคราะห์แนวโน้มการใช้ Bandwidth ย้อนหลัง 30–90 วัน เพื่อคาดการณ์พอร์ตที่ใกล้เต็ม
* **Weekly Health Report:** ส่งออกรายงานสรุปสุขภาพเครือข่ายรายสัปดาห์อัตโนมัติ (PDF + ส่งสรุปเข้า LINE Group ทุกเช้าวันจันทร์)
* **Application & Infrastructure Probes:** เพิ่มการมอนิเตอร์ Proxmox API, iDRAC/SNMP Hardware Sensors (Temp/Fan/PSU), DNS, AD, SQL Server และวันหมดอายุ SSL Certificate

## 11. คำแนะนำและมาตรฐานสำหรับ Antigravity (AI Development Guidelines)

### 11.1 Environment Variables ที่จำเป็น (`.env`)

```env
# App & Auth
APP_NAME=Netra
APP_ENV=local
APP_URL=http://localhost:8000
APP_TIMEZONE=Asia/Bangkok
NETRA_POLLER_TOKEN=change_this_to_a_strong_random_64_char_secret

# Database (PostgreSQL + TimescaleDB)
DB_CONNECTION=pgsql
DB_HOST=netra-db
DB_PORT=5432
DB_DATABASE=netra
DB_USERNAME=netra
DB_PASSWORD=secret_password

# Redis, Queue & Reverb
QUEUE_CONNECTION=redis
REDIS_HOST=netra-redis
REDIS_PORT=6379
REDIS_PREFIX=netra:
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=netra-app
REVERB_APP_KEY=netra-key
REVERB_APP_SECRET=netra-secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

# Go Poller Config
POLLER_API_URL=http://netra-web:8000/api/internal/poller/targets
POLLER_POLL_INTERVAL=60s
POLLER_TOPOLOGY_INTERVAL=300s
POLLER_WORKER_CONCURRENCY=15

# LINE Messaging API (Fallback Defaults — แนะนำให้ตั้งค่าหลักผ่านหน้า Settings/Notifications.vue)
LINE_CHANNEL_ACCESS_TOKEN=
LINE_CHANNEL_SECRET=
LINE_DEFAULT_TARGET_ID=
LINE_ALERT_COOLDOWN_MINUTES=15
LINE_ALERT_AGGREGATE_WINDOW_SEC=20
```

### 11.2 ลำดับการพัฒนาที่แนะนำสำหรับ Agent

1. เริ่มจากสร้าง **Docker Compose** และตรวจสอบให้ `netra-db` (TimescaleDB) + `netra-redis` รันผ่านก่อน
2. สร้าง **Laravel Migrations + Models + Seeder (พร้อม Mock Topology Data 15–20 อุปกรณ์)** เพื่อให้สามารถพัฒนาและทดสอบหน้า **Vue Flow** ควบคู่ไปกับการพัฒนา **Go Poller** ได้ทันทีโดยไม่ต้องรอฮาร์ดแวร์จริงครบทุกตัว
3. พัฒนา **Go Poller** โดยแยก Unit Test สำหรับ `correlator/engine.go` (ทดสอบกรณี LLDP ซ้ำสองฝั่ง, LAG หลุดบางเส้น, MAC+ARP ตัด Uplink Port และ Counter Wrap/Reboot) ให้ผ่านทั้งหมดก่อนเชื่อมต่ออุปกรณ์จริง
4. พัฒนา **LINE Messaging API Module** พร้อม Mock HTTP Tests (`Http::fake()`) เพื่อยืนยันว่า Flex Message JSON, `X-Line-Signature`, `X-Line-Retry-Key`, Alert Aggregation และ Cooldown ทำงานถูกต้อง 100% ก่อนเชื่อมต่อ LINE OA จริง
5. ตรวจสอบประสิทธิภาพการ Query ของ TimescaleDB และ Memory Usage ของ Go Poller หลังรันต่อเนื่อง

### 11.3 มาตรฐาน Git และโค้ด (Engineering Standards)

* **Branching Strategy:** ใช้คำนำหน้า `feature_<module_name>` สำหรับฟีเจอร์ใหม่ (เช่น `feature_poller_snmp`, `feature_vueflow_canvas`, `feature_line_messaging_alerts`) และ `hotfix_<issue>` สำหรับการแก้บั๊กด่วน
* **Commit Messages:** อธิบายชัดเจนว่าเปลี่ยนแปลงอะไรและเพื่ออะไร (เช่น `feat(alerts): add LINE Messaging API Flex builder and anti-storm aggregation`)
* **Code Quality:**
  * ฝั่ง Laravel: ใช้ Form Request Validation, Eloquent Resource สำหรับจัดรูป JSON และ PHPUnit/Pest tests สำหรับ Internal API, Alert Rules และ LINE Webhook/Push
  * ฝั่ง Vue 3: ใช้ TypeScript Strict Mode แยก Interface ของ Node/Edge/Telemetry ไว้ใน `resources/js/types/topology.ts`
  * ฝั่ง Go: ใช้ `context.Context` รองรับ Graceful Shutdown (`SIGINT`/`SIGTERM`), Structured Logging (`log/slog`) และเขียน Unit Tests ครอบคลุม Logic สำคัญทั้งหมด