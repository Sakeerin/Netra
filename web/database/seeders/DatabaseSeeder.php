<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceInterface;
use App\Models\InterfaceMetric;
use App\Models\MacArpEntry;
use App\Models\NotificationChannel;
use App\Models\ServiceProbe;
use App\Models\TopologyLayout;
use App\Models\TopologyLink;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@netra.local'],
            [
                'name' => 'Admin',
                'role' => 'admin',
                'password' => Hash::make('password'),
            ]
        );

        // Realistic 18-device NOC Inventory & Coordinates matching NOC Reference Diagram
        $deviceDefinitions = [
            [
                'name' => 'FortiGate-100F-Edge',
                'sys_name' => 'fg100f-hq-fw01',
                'sys_descr' => 'Fortinet FortiGate-100F v7.4.5 Next-Gen Firewall',
                'ip_address' => '10.0.1.1',
                'mac_address' => '00:09:0f:09:00:01',
                'device_type' => 'firewall',
                'vendor' => 'Fortinet',
                'model' => 'FG-100F',
                'snmp_version' => 'v3',
                'status' => 'up',
                'latency_ms' => 0.85,
                'pos' => [470, 50],
            ],
            [
                'name' => 'ISP-NID-Uplink01',
                'sys_name' => 'isp-metro-nid01',
                'sys_descr' => 'Carrier Ethernet Demarcation Switch (Discovered via LLDP)',
                'ip_address' => null,
                'mac_address' => 'f4:cf:e2:99:00:01',
                'device_type' => 'router',
                'vendor' => 'Cisco',
                'model' => 'ME-3400',
                'is_managed' => false,
                'snmp_version' => 'none',
                'status' => 'up',
                'latency_ms' => null,
                'pos' => [820, 50],
            ],
            [
                'name' => 'Cisco C1300-24XS',
                'sys_name' => 'c1300-core-sw01',
                'sys_descr' => 'Cisco Catalyst C1300-24XS 10G Managed Stack Switch, Stack 8',
                'ip_address' => '10.0.1.200',
                'mac_address' => '00:1a:2b:10:01:c8',
                'device_type' => 'switch',
                'vendor' => 'Cisco',
                'model' => 'C1300-24XS · Stack 8',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 1.18,
                'pos' => [470, 230],
            ],
            [
                'name' => 'DELL X1026P',
                'sys_name' => 'dell-x1026p-sw02',
                'sys_descr' => 'Dell Networking X1026P 24-Port Gigabit PoE+ Smart Managed Switch',
                'ip_address' => '10.0.1.100',
                'mac_address' => '00:1a:2b:10:01:64',
                'device_type' => 'switch',
                'vendor' => 'Dell',
                'model' => 'X1026P',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 1.54,
                'pos' => [830, 230],
            ],
            [
                'name' => 'C1200-48T-4X - Core2',
                'sys_name' => 'c1200-48t-4x-sw03',
                'sys_descr' => 'Cisco C1200-48T-4X 48-Port GE + 4x10G SFP+ Switch',
                'ip_address' => '10.0.1.44',
                'mac_address' => '00:1a:2b:10:01:2c',
                'device_type' => 'switch',
                'vendor' => 'Cisco',
                'model' => 'C1200-48T-4X',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 1.42,
                'pos' => [540, 430],
            ],
            [
                'name' => 'WiseNAS',
                'sys_name' => 'wisenas.hq.local',
                'sys_descr' => 'TrueNAS SCALE Enterprise Storage Appliance',
                'ip_address' => '10.0.1.7',
                'mac_address' => '0c:c4:7a:10:01:07',
                'device_type' => 'nas',
                'vendor' => 'TrueNAS / iXsystems',
                'model' => 'TrueNAS-R20',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 0.92,
                'pos' => [80, 230],
            ],
            [
                'name' => 'AD-DNS-SRV01',
                'sys_name' => 'ad-dns-srv01.hq.local',
                'sys_descr' => 'Windows Server 2025 Active Directory & DNS Primary',
                'ip_address' => '10.0.1.10',
                'mac_address' => '00:50:56:10:01:0a',
                'device_type' => 'server',
                'vendor' => 'Dell',
                'model' => 'PowerEdge R650',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 0.65,
                'pos' => [110, 60],
            ],
            [
                'name' => 'THINKSTATIONPG01',
                'sys_name' => 'THINKSTATIONPG01',
                'sys_descr' => 'Windows Server 2022 Datacenter — Lenovo ThinkStation P620',
                'ip_address' => '10.0.1.9',
                'mac_address' => 'e8:6a:64:10:01:09',
                'device_type' => 'server',
                'vendor' => 'Lenovo',
                'model' => 'ThinkStation P620',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 1.12,
                'pos' => [90, 560],
            ],
            [
                'name' => 'pve',
                'sys_name' => 'pve-node01',
                'sys_descr' => 'Linux pve 6.8.12-pve Proxmox VE 8.2 Node',
                'ip_address' => '10.0.1.20',
                'mac_address' => 'bc:24:11:10:01:14',
                'device_type' => 'hypervisor',
                'vendor' => 'Proxmox',
                'model' => 'Proxmox Node',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 0.74,
                'pos' => [1080, 430],
            ],
            [
                'name' => 'wisevmhost2',
                'sys_name' => 'wisevmhost2.hq.local',
                'sys_descr' => 'VMware ESXi 8.0.2 build-22380479 x86_64',
                'ip_address' => '10.0.1.21',
                'mac_address' => '00:50:56:10:01:15',
                'device_type' => 'hypervisor',
                'vendor' => 'VMware',
                'model' => 'ESXi 8.0',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 0.88,
                'pos' => [540, 620],
            ],
            [
                'name' => 'Aruba AP303 (Floor 1)',
                'sys_name' => 'aruba-ap303-fl1',
                'sys_descr' => 'ArubaOS MODEL: Aruba AP303 Dual-Radio 802.11ac Wireless AP',
                'ip_address' => '10.0.1.36',
                'mac_address' => '20:4c:03:10:01:24',
                'device_type' => 'ap',
                'vendor' => 'Aruba / HPE',
                'model' => 'AP303',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 2.35,
                'pos' => [1160, 140],
            ],
            [
                'name' => 'Aruba AP303 (Floor 2)',
                'sys_name' => 'aruba-ap303-fl2',
                'sys_descr' => 'ArubaOS MODEL: Aruba AP303 Dual-Radio 802.11ac Wireless AP',
                'ip_address' => '10.0.1.35',
                'mac_address' => '20:4c:03:10:01:23',
                'device_type' => 'ap',
                'vendor' => 'Aruba / HPE',
                'model' => 'AP303',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 2.61,
                'pos' => [1160, 240],
            ],
            [
                'name' => 'Aruba AP303 (Boardroom)',
                'sys_name' => 'aruba-ap303-mtg',
                'sys_descr' => 'ArubaOS MODEL: Aruba AP303 Dual-Radio 802.11ac Wireless AP',
                'ip_address' => '10.0.1.48',
                'mac_address' => '20:4c:03:10:01:30',
                'device_type' => 'ap',
                'vendor' => 'Aruba / HPE',
                'model' => 'AP303',
                'snmp_version' => 'v2c',
                'status' => 'warning',
                'latency_ms' => 14.80,
                'pos' => [1160, 340],
            ],
            [
                'name' => 'idrac-9KCQ474',
                'sys_name' => 'idrac-9KCQ474',
                'sys_descr' => 'Integrated Dell Remote Access Controller 9 (iDRAC9)',
                'ip_address' => '10.0.1.52',
                'mac_address' => 'd0:94:66:10:01:34',
                'device_type' => 'idrac',
                'vendor' => 'Dell',
                'model' => 'iDRAC9',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 1.95,
                'pos' => [290, 420],
            ],
            [
                'name' => 'iDRAC-FPKRRK2',
                'sys_name' => 'iDRAC-FPKRRK2',
                'sys_descr' => 'Integrated Dell Remote Access Controller 9 (iDRAC9)',
                'ip_address' => '10.0.1.47',
                'mac_address' => 'd0:94:66:10:01:2f',
                'device_type' => 'idrac',
                'vendor' => 'Dell',
                'model' => 'iDRAC9',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 2.08,
                'pos' => [830, 430],
            ],
            [
                'name' => 'idrac-CKCQ474',
                'sys_name' => 'idrac-CKCQ474',
                'sys_descr' => 'Integrated Dell Remote Access Controller 9 (iDRAC9)',
                'ip_address' => '10.0.1.51',
                'mac_address' => 'd0:94:66:10:01:33',
                'device_type' => 'idrac',
                'vendor' => 'Dell',
                'model' => 'iDRAC9',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 1.88,
                'pos' => [300, 620],
            ],
            [
                'name' => 'iDRAC-5ZS8QD3',
                'sys_name' => 'iDRAC-5ZS8QD3',
                'sys_descr' => 'Integrated Dell Remote Access Controller 9 (iDRAC9)',
                'ip_address' => '10.0.1.49',
                'mac_address' => 'd0:94:66:10:01:31',
                'device_type' => 'idrac',
                'vendor' => 'Dell',
                'model' => 'iDRAC9',
                'snmp_version' => 'none',
                'status' => 'down',
                'latency_ms' => null,
                'pos' => [70, 420],
            ],
            [
                'name' => 'IP-Phone-NOC-101',
                'sys_name' => 'sip-noc-101',
                'sys_descr' => 'Yealink SIP-T46U VoIP Enterprise Phone',
                'ip_address' => '10.0.1.101',
                'mac_address' => '80:5e:c0:10:01:65',
                'device_type' => 'ip_phone',
                'vendor' => 'Yealink',
                'model' => 'SIP-T46U',
                'snmp_version' => 'none',
                'status' => 'up',
                'latency_ms' => 1.70,
                'pos' => null, // Unplaced device (ICMP up, no LLDP/MAC match yet)
            ],
        ];

        $devicesByName = [];
        foreach ($deviceDefinitions as $def) {
            $pos = $def['pos'] ?? null;
            unset($def['pos']);

            $device = Device::where('name', $def['name'])->first() ?? new Device();
            $device->fill(array_merge([
                'is_managed' => true,
                'snmp_port' => 161,
                'sys_uptime_ticks' => 86_400_00 * 14,
                'last_polled_at' => now()->subSeconds(15),
            ], $def));

            if ($device->is_managed && $device->snmp_version === 'v2c') {
                $device->setSnmpCredentials(['community' => 'netra_ro']);
            } elseif ($device->is_managed && $device->snmp_version === 'v3') {
                $device->setSnmpCredentials([
                    'username' => 'netra_snmpv3',
                    'security_level' => 'authPriv',
                    'auth_protocol' => 'SHA',
                    'auth_passphrase' => 'NetraAuthPass2026!',
                    'priv_protocol' => 'AES',
                    'priv_passphrase' => 'NetraPrivPass2026!',
                ]);
            }

            $device->save();
            $devicesByName[$device->name] = $device;

            if ($pos !== null) {
                TopologyLayout::updateOrCreate(
                    ['map_key' => 'default', 'device_id' => $device->id],
                    [
                        'pos_x' => $pos[0],
                        'pos_y' => $pos[1],
                        'is_locked' => false,
                        'updated_by' => $admin->id,
                        'updated_at' => now(),
                    ]
                );
            }
        }

        // Helper to create/update DeviceInterface quickly
        $upsertIf = function (Device $dev, int $idx, string $name, int $speedMbps, float $utilPct = 0.0, bool $isUplink = false, int $oper = 1, ?string $alias = null): DeviceInterface {
            $inBps = (int) round($speedMbps * 1_000_000 * ($utilPct / 100.0));
            $outBps = (int) round($inBps * 0.45);

            return DeviceInterface::updateOrCreate(
                ['device_id' => $dev->id, 'if_index' => $idx],
                [
                    'if_name' => $name,
                    'if_alias' => $alias,
                    'speed_mbps' => $speedMbps,
                    'admin_status' => 1,
                    'oper_status' => $oper,
                    'is_uplink' => $isUplink,
                    'last_in_bps' => $inBps,
                    'last_out_bps' => $outBps,
                    'last_util_pct' => $utilPct,
                    'last_polled_at' => now(),
                ]
            );
        };

        $fw = $devicesByName['FortiGate-100F-Edge'];
        $isp = $devicesByName['ISP-NID-Uplink01'];
        $core = $devicesByName['Cisco C1300-24XS'];
        $dell = $devicesByName['DELL X1026P'];
        $core2 = $devicesByName['C1200-48T-4X - Core2'];
        $nas = $devicesByName['WiseNAS'];
        $ad = $devicesByName['AD-DNS-SRV01'];
        $think = $devicesByName['THINKSTATIONPG01'];
        $pve = $devicesByName['pve'];
        $esxi = $devicesByName['wisevmhost2'];
        $ap1 = $devicesByName['Aruba AP303 (Floor 1)'];
        $ap2 = $devicesByName['Aruba AP303 (Floor 2)'];
        $ap3 = $devicesByName['Aruba AP303 (Boardroom)'];
        $idrac1 = $devicesByName['idrac-9KCQ474'];
        $idrac2 = $devicesByName['iDRAC-FPKRRK2'];
        $idrac3 = $devicesByName['idrac-CKCQ474'];
        $idracDown = $devicesByName['iDRAC-5ZS8QD3'];

        // Core Uplinks & Infrastructure Interfaces
        $ifFwWan = $upsertIf($fw, 2, 'wan1', 1000, 18.4, true, 1, 'Metro Fiber ISP');
        $ifFwLan = $upsertIf($fw, 1, 'x1', 10000, 8.6, true, 1, 'Downlink to C1300 Core');
        $ifCoreToFw = $upsertIf($core, 1, 'Te1/0/1', 10000, 8.6, true, 1, 'Uplink to FortiGate-100F');
        $ifCoreToDell = $upsertIf($core, 2, 'Te1/0/2', 10000, 12.4, true, 1, 'Trunk to DELL X1026P');
        $ifDellToCore = $upsertIf($dell, 25, 'Te1/0/1', 10000, 12.4, true, 1, 'Uplink to C1300');
        $ifCoreToCore2 = $upsertIf($core, 23, 'Te1/0/23', 10000, 5.2, true, 1, 'Trunk to C1200-48T-4X');
        $ifCore2ToCore = $upsertIf($core2, 49, 'te4', 10000, 5.2, true, 1, 'Uplink to C1300');

        // Storage 20G LACP Bond & High-Utilization Server Link
        $ifCorePo1 = $upsertIf($core, 100, 'Po1', 20000, 24.5, false, 1, 'LACP 20G WiseNAS');
        $ifNasBond = $upsertIf($nas, 5, 'bond0', 20000, 24.5, false, 1, '20G Storage Bond');
        $ifCoreToAd = $upsertIf($core, 10, 'Te1/0/10', 10000, 3.8, false, 1, 'AD-DNS-SRV01');
        $ifAdNic = $upsertIf($ad, 1, 'eth0', 10000, 3.8, false, 1);
        $ifCoreToThink = $upsertIf($core, 22, 'Gi1/0/22', 1000, 74.2, false, 1, 'Backup Render Job');
        $ifThinkNic = $upsertIf($think, 1, 'Ethernet1', 1000, 74.2, false, 1);

        // iDRAC Out-of-Band Ports
        $ifCoreIdrac1 = $upsertIf($core, 16, 'Gi1/0/16', 1000, 0.4, false, 1);
        $ifCoreIdrac3 = $upsertIf($core, 15, 'Gi1/0/15', 1000, 0.3, false, 1);
        $ifCoreIdracDown = $upsertIf($core, 14, 'Gi1/0/14', 1000, 0.0, false, 2);
        $ifDellIdrac2 = $upsertIf($dell, 21, 'Gi1/0/21', 1000, 0.5, false, 1);

        // DELL X1026P PoE Ports for Aruba APs + Proxmox
        $ifDellAp1 = $upsertIf($dell, 15, 'gi1/0/15', 1000, 9.1, false, 1);
        $ifDellAp2 = $upsertIf($dell, 16, 'gi1/0/16', 1000, 6.4, false, 1);
        $ifDellAp3 = $upsertIf($dell, 17, 'gi1/0/17', 1000, 4.2, false, 1);
        $ifDellPve = $upsertIf($dell, 19, 'Gi1/0/19', 1000, 19.8, false, 1);

        // C1200 Port for ESXi wisevmhost2
        $ifCore2Esxi = $upsertIf($core2, 12, 'Gi1/0/12', 1000, 15.6, false, 1);

        $linkDefinitions = [
            // Tier 1 Confirmed Infrastructure & External LLDP
            ['key' => 'lldp:fw-isp', 'src' => $fw, 'src_if' => $ifFwWan, 'dst' => $isp, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
            ['key' => 'lldp:core-fw', 'src' => $core, 'src_if' => $ifCoreToFw, 'dst' => $fw, 'dst_if' => $ifFwLan, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 10000, 'status' => 'up'],
            ['key' => 'lldp:core-dell', 'src' => $core, 'src_if' => $ifCoreToDell, 'dst' => $dell, 'dst_if' => $ifDellToCore, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 10000, 'status' => 'up'],
            ['key' => 'cdp:core-core2', 'src' => $core, 'src_if' => $ifCoreToCore2, 'dst' => $core2, 'dst_if' => $ifCore2ToCore, 'proto' => 'cdp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 10000, 'status' => 'up'],

            // Tier 1 LAG 20G x2 Bond
            ['key' => 'lag:core-wisenas', 'src' => $core, 'src_if' => $ifCorePo1, 'dst' => $nas, 'dst_if' => $ifNasBond, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => true, 'tot' => 2, 'act' => 2, 'speed' => 20000, 'status' => 'up'],

            // Servers (including 1 high_util >= 70% link!)
            ['key' => 'lldp:core-ad', 'src' => $core, 'src_if' => $ifCoreToAd, 'dst' => $ad, 'dst_if' => $ifAdNic, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 10000, 'status' => 'up'],
            ['key' => 'lldp:core-think', 'src' => $core, 'src_if' => $ifCoreToThink, 'dst' => $think, 'dst_if' => $ifThinkNic, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'high_util'],

            // Aruba Wireless APs on DELL X1026P (Demonstrates AP Group Clustering!)
            ['key' => 'lldp:dell-ap1', 'src' => $dell, 'src_if' => $ifDellAp1, 'dst' => $ap1, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
            ['key' => 'lldp:dell-ap2', 'src' => $dell, 'src_if' => $ifDellAp2, 'dst' => $ap2, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
            ['key' => 'lldp:dell-ap3', 'src' => $dell, 'src_if' => $ifDellAp3, 'dst' => $ap3, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],

            // iDRAC Management Ports (including 1 Down Link!)
            ['key' => 'lldp:core-idrac1', 'src' => $core, 'src_if' => $ifCoreIdrac1, 'dst' => $idrac1, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
            ['key' => 'lldp:dell-idrac2', 'src' => $dell, 'src_if' => $ifDellIdrac2, 'dst' => $idrac2, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
            ['key' => 'lldp:core-idrac3', 'src' => $core, 'src_if' => $ifCoreIdrac3, 'dst' => $idrac3, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
            ['key' => 'lldp:core-idrac-down', 'src' => $core, 'src_if' => $ifCoreIdracDown, 'dst' => $idracDown, 'dst_if' => null, 'proto' => 'lldp', 'conf' => 'confirmed', 'lag' => false, 'tot' => 1, 'act' => 0, 'speed' => 1000, 'status' => 'down'],

            // Tier 2 Estimated Links (MAC + ARP) for Hypervisors
            ['key' => 'mac_arp:dell-pve', 'src' => $dell, 'src_if' => $ifDellPve, 'dst' => $pve, 'dst_if' => null, 'proto' => 'mac_arp', 'conf' => 'estimated', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
            ['key' => 'mac_arp:core2-esxi', 'src' => $core2, 'src_if' => $ifCore2Esxi, 'dst' => $esxi, 'dst_if' => null, 'proto' => 'mac_arp', 'conf' => 'estimated', 'lag' => false, 'tot' => 1, 'act' => 1, 'speed' => 1000, 'status' => 'up'],
        ];

        // Clear older sample canonical keys if re-seeding
        TopologyLink::query()->delete();

        foreach ($linkDefinitions as $ld) {
            TopologyLink::create([
                'canonical_key' => $ld['key'],
                'src_device_id' => $ld['src']->id,
                'src_interface_id' => $ld['src_if']?->id,
                'dst_device_id' => $ld['dst']->id,
                'dst_interface_id' => $ld['dst_if']?->id,
                'discovery_protocol' => $ld['proto'],
                'confidence' => $ld['conf'],
                'is_lag' => $ld['lag'],
                'lag_member_total' => $ld['tot'],
                'lag_member_active' => $ld['act'],
                'speed_mbps' => $ld['speed'],
                'status' => $ld['status'],
                'missed_polls' => 0,
                'last_seen_at' => now(),
            ]);
        }

        Alert::updateOrCreate(
            ['fingerprint' => 'device_down:'.$idracDown->id, 'status' => 'open'],
            [
                'device_id' => $idracDown->id,
                'severity' => 'critical',
                'rule_type' => 'device_down',
                'message' => 'อุปกรณ์ iDRAC-5ZS8QD3 (10.0.1.49) ไม่ตอบสนองต่อ ICMP Ping ติดต่อกันเกิน 2 นาที',
                'metadata' => ['ip_address' => '10.0.1.49', 'missed_pings' => 3],
                'triggered_at' => now()->subMinutes(12),
            ]
        );

        // Seed 12 historical time-series samples (past 60 minutes) per active interface for Drawer Charts
        InterfaceMetric::query()->delete();
        $seededInterfaces = [
            $ifCoreToFw, $ifCoreToDell, $ifCoreToCore2, $ifCorePo1, $ifCoreToThink, $ifDellPve, $ifCore2Esxi,
        ];
        $metricRows = [];
        for ($step = 11; $step >= 0; $step--) {
            $sampleTime = now()->subMinutes($step * 5)->startOfMinute();
            foreach ($seededInterfaces as $iface) {
                $wave = 0.82 + (($step % 4) * 0.08);
                $util = min(100.0, round($iface->last_util_pct * $wave, 2));
                $inBps = (int) round($iface->speed_mbps * 1_000_000 * ($util / 100.0));
                $outBps = (int) round($inBps * 0.48);

                $metricRows[] = [
                    'time' => $sampleTime,
                    'interface_id' => $iface->id,
                    'device_id' => $iface->device_id,
                    'in_bps' => $inBps,
                    'out_bps' => $outBps,
                    'util_pct' => $util,
                    'in_errors_delta' => 0,
                    'out_errors_delta' => 0,
                    'oper_status' => $iface->oper_status,
                ];
            }
        }
        InterfaceMetric::insert($metricRows);

        // Seed realistic MAC / ARP Lookup Table entries across Core & Access Switches
        $macEntries = [
            ['sw' => $core, 'if' => $ifCorePo1, 'vlan' => 10, 'mac' => '0c:c4:7a:10:01:07', 'ip' => '10.0.1.7', 'oui' => 'Supermicro / iXsystems'],
            ['sw' => $core, 'if' => $ifCoreToAd, 'vlan' => 10, 'mac' => '00:50:56:10:01:0a', 'ip' => '10.0.1.10', 'oui' => 'Dell Inc.'],
            ['sw' => $core, 'if' => $ifCoreToThink, 'vlan' => 20, 'mac' => 'e8:6a:64:10:01:09', 'ip' => '10.0.1.9', 'oui' => 'LCFC(HeFei) / Lenovo'],
            ['sw' => $core, 'if' => $ifCoreIdrac1, 'vlan' => 99, 'mac' => 'd0:94:66:10:01:34', 'ip' => '10.0.1.52', 'oui' => 'Dell Inc. (iDRAC)'],
            ['sw' => $core, 'if' => $ifCoreIdrac3, 'vlan' => 99, 'mac' => 'd0:94:66:10:01:33', 'ip' => '10.0.1.51', 'oui' => 'Dell Inc. (iDRAC)'],
            ['sw' => $dell, 'if' => $ifDellPve, 'vlan' => 10, 'mac' => 'bc:24:11:10:01:14', 'ip' => '10.0.1.20', 'oui' => 'Proxmox Server Solutions GmbH'],
            ['sw' => $dell, 'if' => $ifDellAp1, 'vlan' => 30, 'mac' => '20:4c:03:10:01:24', 'ip' => '10.0.1.36', 'oui' => 'Aruba, a Hewlett Packard Enterprise'],
            ['sw' => $dell, 'if' => $ifDellAp2, 'vlan' => 30, 'mac' => '20:4c:03:10:01:23', 'ip' => '10.0.1.35', 'oui' => 'Aruba, a Hewlett Packard Enterprise'],
            ['sw' => $dell, 'if' => $ifDellAp3, 'vlan' => 30, 'mac' => '20:4c:03:10:01:30', 'ip' => '10.0.1.48', 'oui' => 'Aruba, a Hewlett Packard Enterprise'],
            ['sw' => $dell, 'if' => $ifDellIdrac2, 'vlan' => 99, 'mac' => 'd0:94:66:10:01:2f', 'ip' => '10.0.1.47', 'oui' => 'Dell Inc. (iDRAC)'],
            ['sw' => $core2, 'if' => $ifCore2Esxi, 'vlan' => 10, 'mac' => '00:50:56:10:01:15', 'ip' => '10.0.1.21', 'oui' => 'VMware, Inc.'],
            ['sw' => $core, 'if' => $ifCoreToDell, 'vlan' => 1, 'mac' => '00:1a:2b:10:01:64', 'ip' => '10.0.1.100', 'oui' => 'Dell Networking (Uplink)'],
        ];

        foreach ($macEntries as $me) {
            MacArpEntry::updateOrCreate(
                [
                    'switch_id' => $me['sw']->id,
                    'interface_id' => $me['if']->id,
                    'mac_address' => $me['mac'],
                ],
                [
                    'vlan_id' => $me['vlan'],
                    'ip_address' => $me['ip'],
                    'vendor_oui' => $me['oui'],
                    'last_seen_at' => now(),
                ]
            );
        }

        // Seed sample NotificationChannel (inactive until real LINE Token configured, or ready for test)
        if (NotificationChannel::count() === 0) {
            $ch = new NotificationChannel([
                'name' => 'NOC IT Group (LINE Official Account)',
                'driver' => 'line_messaging',
                'severities' => ['critical', 'warning'],
                'notify_on_resolved' => true,
                'cooldown_minutes' => 15,
                'quiet_hours_start' => '22:00',
                'quiet_hours_end' => '07:00',
                'bypass_quiet_for_critical' => true,
                'is_active' => false,
            ]);
            $ch->setConfig([
                'channel_access_token' => '',
                'channel_secret' => '',
                'target_ids' => ['C0123456789abcdef0123456789abcdef'],
            ]);
            $ch->save();
        }

        // Seed multi-day upward growth samples on Gi1/0/22 so CapacityForecastService demonstrates days-to-80% projection
        $growthRows = [];
        for ($dayAgo = 7; $dayAgo >= 1; $dayAgo--) {
            $sampleTime = now()->subDays($dayAgo)->startOfHour();
            $util = round(74.2 - ($dayAgo * 1.4), 2);
            $inBps = (int) round(1000 * 1_000_000 * ($util / 100.0));
            $growthRows[] = [
                'time' => $sampleTime,
                'interface_id' => $ifCoreToThink->id,
                'device_id' => $core->id,
                'in_bps' => $inBps,
                'out_bps' => (int) round($inBps * 0.4),
                'util_pct' => $util,
                'in_errors_delta' => 0,
                'out_errors_delta' => 0,
                'oper_status' => 1,
            ];
        }
        InterfaceMetric::insert($growthRows);

        // Seed Phase 4 Enterprise Application, Hardware Sensor & SSL Certificate Probes
        $probeSeeds = [
            [
                'device_id' => $ad->id,
                'name' => 'Active Directory Domain Controller (LDAPS)',
                'probe_type' => 'tcp_service',
                'service_category' => 'microsoft',
                'target' => '10.0.1.10',
                'port' => 636,
                'status' => 'up',
                'latency_ms' => 1.8,
                'last_message' => 'TCP พอร์ต 636 พร้อมใช้งาน (1.8 ms)',
            ],
            [
                'device_id' => $ad->id,
                'name' => 'Internal Corporate DNS Primary',
                'probe_type' => 'dns',
                'service_category' => 'microsoft',
                'target' => '10.0.1.10',
                'port' => 53,
                'status' => 'up',
                'latency_ms' => 2.4,
                'last_message' => 'DNS Resolve สำเร็จ -> 10.0.1.200 (2.4 ms)',
            ],
            [
                'device_id' => $think->id,
                'name' => 'SQL Server Production ERP',
                'probe_type' => 'tcp_service',
                'service_category' => 'database',
                'target' => '10.0.1.9',
                'port' => 1433,
                'status' => 'up',
                'latency_ms' => 3.1,
                'last_message' => 'TCP พอร์ต 1433 พร้อมใช้งาน (3.1 ms)',
            ],
            [
                'device_id' => $pve->id,
                'name' => 'Proxmox VE Cluster Node API (pve)',
                'probe_type' => 'proxmox_api',
                'service_category' => 'virtualization',
                'target' => '10.0.1.20',
                'port' => 8006,
                'status' => 'up',
                'latency_ms' => 11.5,
                'metrics' => ['cpu_pct' => 28.4, 'mem_pct' => 61.2, 'node_status' => 'online'],
                'last_message' => 'Proxmox Node online · CPU 28.4% · RAM 61.2%',
            ],
            [
                'device_id' => $idrac1->id,
                'name' => 'Dell iDRAC9 Thermal, Fan & PSU Sensor',
                'probe_type' => 'hardware_sensor',
                'service_category' => 'hardware',
                'target' => '10.0.1.52',
                'port' => 161,
                'status' => 'up',
                'latency_ms' => 6.2,
                'metrics' => ['temp_celsius' => 24.5, 'psu_status' => 'ok', 'fan_status' => 'ok'],
                'last_message' => 'Inlet Temp 24.5 °C · PSU OK · Fan OK',
            ],
            [
                'device_id' => $fw->id,
                'name' => 'VPN SSL Portal (vpn.hq.local)',
                'probe_type' => 'ssl_cert',
                'service_category' => 'ssl',
                'target' => 'vpn.hq.local',
                'port' => 443,
                'status' => 'warning',
                'latency_ms' => 14.2,
                'ssl_expires_at' => now()->addDays(12),
                'ssl_days_remaining' => 12,
                'ssl_issuer' => "Let's Encrypt",
                'last_message' => "ใบรับรอง SSL เหลืออายุ 12 วัน (ผู้ออก: Let's Encrypt)",
            ],
            [
                'device_id' => null,
                'name' => 'ERP HTTPS Certificate (erp.hq.local)',
                'probe_type' => 'ssl_cert',
                'service_category' => 'ssl',
                'target' => 'erp.hq.local',
                'port' => 443,
                'status' => 'up',
                'latency_ms' => 9.6,
                'ssl_expires_at' => now()->addDays(148),
                'ssl_days_remaining' => 148,
                'ssl_issuer' => 'DigiCert Inc',
                'last_message' => 'ใบรับรอง SSL เหลืออายุ 148 วัน (ผู้ออก: DigiCert Inc)',
            ],
        ];

        foreach ($probeSeeds as $ps) {
            ServiceProbe::updateOrCreate(
                ['name' => $ps['name']],
                array_merge([
                    'warn_days_before_expiry' => 30,
                    'critical_days_before_expiry' => 7,
                    'is_active' => true,
                    'last_checked_at' => now()->subMinutes(2),
                ], $ps)
            );
        }
    }
}
