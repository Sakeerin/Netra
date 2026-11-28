<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceInterface;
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

        // Realistic 18-device NOC Inventory inspired by Netra spec & reference NOC layout
        $deviceDefinitions = [
            [
                'name' => 'Cisco C1300-24XS',
                'sys_name' => 'c1300-core-sw01',
                'sys_descr' => 'Cisco Catalyst C1300-24XS 10G Managed Stack Switch, Stack 8',
                'ip_address' => '10.0.1.200',
                'mac_address' => '00:1a:2b:10:01:c8',
                'device_type' => 'switch',
                'vendor' => 'Cisco',
                'model' => 'C1300-24XS',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 1.18,
                'pos' => [520, 320],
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
                'pos' => [760, 260],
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
                'pos' => [610, 470],
            ],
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
                'pos' => [520, 110],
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
                'pos' => [180, 260],
            ],
            [
                'name' => 'pve',
                'sys_name' => 'pve-node01',
                'sys_descr' => 'Linux pve 6.8.12-pve Proxmox VE 8.2 Node',
                'ip_address' => '10.0.1.20',
                'mac_address' => 'bc:24:11:10:01:14',
                'device_type' => 'hypervisor',
                'vendor' => 'Proxmox',
                'model' => 'Proxmox VE 8',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 0.74,
                'pos' => [980, 430],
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
                'pos' => [500, 620],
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
                'pos' => [200, 560],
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
                'pos' => [240, 120],
            ],
            [
                'name' => 'Aruba AP303 (Floor 1)',
                'sys_name' => 'aruba-ap303-fl1',
                'sys_descr' => 'ArubaOSMODEL: Aruba AP303 Dual-Radio 802.11ac Wireless AP',
                'ip_address' => '10.0.1.36',
                'mac_address' => '20:4c:03:10:01:24',
                'device_type' => 'ap',
                'vendor' => 'Aruba / HPE',
                'model' => 'AP303',
                'snmp_version' => 'v2c',
                'status' => 'up',
                'latency_ms' => 2.35,
                'pos' => [1040, 240],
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
                'pos' => [840, 110],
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
                'pos' => [420, 100],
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
                'pos' => [340, 430],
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
                'pos' => [780, 440],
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
                'pos' => [300, 650],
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
                'pos' => [140, 430],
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
                'pos' => null, // Unplaced example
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
                'pos' => [760, 80],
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
                'sys_uptime_ticks' => 86_400_00 * 14, // 14 days
                'last_polled_at' => now()->subSeconds(18),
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

        // Seed representative interfaces & links for core switches
        $core = $devicesByName['Cisco C1300-24XS'];
        $dell = $devicesByName['DELL X1026P'];
        $core2 = $devicesByName['C1200-48T-4X - Core2'];
        $fw = $devicesByName['FortiGate-100F-Edge'];
        $nas = $devicesByName['WiseNAS'];
        $pve = $devicesByName['pve'];

        $ifCoreToFw = DeviceInterface::updateOrCreate(
            ['device_id' => $core->id, 'if_index' => 1],
            ['if_name' => 'Te1/0/1', 'if_alias' => 'Uplink to FortiGate-100F', 'speed_mbps' => 10000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => true, 'last_in_bps' => 420_000_000, 'last_out_bps' => 195_000_000, 'last_util_pct' => 4.2, 'last_polled_at' => now()]
        );
        $ifFwToCore = DeviceInterface::updateOrCreate(
            ['device_id' => $fw->id, 'if_index' => 1],
            ['if_name' => 'x1', 'if_alias' => 'LAN Core Trunk', 'speed_mbps' => 10000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => true, 'last_in_bps' => 195_000_000, 'last_out_bps' => 420_000_000, 'last_util_pct' => 4.2, 'last_polled_at' => now()]
        );
        $ifCoreToDell = DeviceInterface::updateOrCreate(
            ['device_id' => $core->id, 'if_index' => 2],
            ['if_name' => 'Te1/0/2', 'if_alias' => 'Trunk to DELL X1026P', 'speed_mbps' => 10000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => true, 'last_in_bps' => 680_000_000, 'last_out_bps' => 310_000_000, 'last_util_pct' => 6.8, 'last_polled_at' => now()]
        );
        $ifDellToCore = DeviceInterface::updateOrCreate(
            ['device_id' => $dell->id, 'if_index' => 25],
            ['if_name' => 'Te1/0/1', 'if_alias' => 'Uplink to C1300 Core', 'speed_mbps' => 10000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => true, 'last_in_bps' => 310_000_000, 'last_out_bps' => 680_000_000, 'last_util_pct' => 6.8, 'last_polled_at' => now()]
        );
        $ifCoreToCore2 = DeviceInterface::updateOrCreate(
            ['device_id' => $core->id, 'if_index' => 23],
            ['if_name' => 'Te1/0/23', 'if_alias' => 'Trunk to C1200-48T-4X', 'speed_mbps' => 10000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => true, 'last_in_bps' => 210_000_000, 'last_out_bps' => 120_000_000, 'last_util_pct' => 2.1, 'last_polled_at' => now()]
        );
        $ifCore2ToCore = DeviceInterface::updateOrCreate(
            ['device_id' => $core2->id, 'if_index' => 49],
            ['if_name' => 'te4', 'if_alias' => 'Uplink to C1300', 'speed_mbps' => 10000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => true, 'last_in_bps' => 120_000_000, 'last_out_bps' => 210_000_000, 'last_util_pct' => 2.1, 'last_polled_at' => now()]
        );
        $ifCoreToNas = DeviceInterface::updateOrCreate(
            ['device_id' => $core->id, 'if_index' => 100],
            ['if_name' => 'Po1', 'if_alias' => 'LACP 20G to WiseNAS', 'speed_mbps' => 20000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => false, 'last_in_bps' => 3_400_000_000, 'last_out_bps' => 1_800_000_000, 'last_util_pct' => 17.0, 'last_polled_at' => now()]
        );
        $ifNasBond = DeviceInterface::updateOrCreate(
            ['device_id' => $nas->id, 'if_index' => 5],
            ['if_name' => 'bond0', 'if_alias' => '20G Storage Bond', 'speed_mbps' => 20000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => false, 'last_in_bps' => 1_800_000_000, 'last_out_bps' => 3_400_000_000, 'last_util_pct' => 17.0, 'last_polled_at' => now()]
        );
        $ifDellToPve = DeviceInterface::updateOrCreate(
            ['device_id' => $dell->id, 'if_index' => 19],
            ['if_name' => 'Gi1/0/19', 'if_alias' => 'Proxmox pve Node', 'speed_mbps' => 1000, 'admin_status' => 1, 'oper_status' => 1, 'is_uplink' => false, 'last_in_bps' => 145_000_000, 'last_out_bps' => 88_000_000, 'last_util_pct' => 14.5, 'last_polled_at' => now()]
        );

        $sampleLinks = [
            [
                'canonical_key' => sprintf('dev:%d:if:%d--dev:%d:if:%d', min($core->id, $fw->id), $core->id < $fw->id ? $ifCoreToFw->id : $ifFwToCore->id, max($core->id, $fw->id), $core->id < $fw->id ? $ifFwToCore->id : $ifCoreToFw->id),
                'src_device_id' => $core->id,
                'src_interface_id' => $ifCoreToFw->id,
                'dst_device_id' => $fw->id,
                'dst_interface_id' => $ifFwToCore->id,
                'discovery_protocol' => 'lldp',
                'confidence' => 'confirmed',
                'is_lag' => false,
                'speed_mbps' => 10000,
                'status' => 'up',
            ],
            [
                'canonical_key' => sprintf('dev:%d:if:%d--dev:%d:if:%d', min($core->id, $dell->id), $core->id < $dell->id ? $ifCoreToDell->id : $ifDellToCore->id, max($core->id, $dell->id), $core->id < $dell->id ? $ifDellToCore->id : $ifCoreToDell->id),
                'src_device_id' => $core->id,
                'src_interface_id' => $ifCoreToDell->id,
                'dst_device_id' => $dell->id,
                'dst_interface_id' => $ifDellToCore->id,
                'discovery_protocol' => 'lldp',
                'confidence' => 'confirmed',
                'is_lag' => false,
                'speed_mbps' => 10000,
                'status' => 'up',
            ],
            [
                'canonical_key' => sprintf('dev:%d:if:%d--dev:%d:if:%d', min($core->id, $core2->id), $core->id < $core2->id ? $ifCoreToCore2->id : $ifCore2ToCore->id, max($core->id, $core2->id), $core->id < $core2->id ? $ifCore2ToCore->id : $ifCoreToCore2->id),
                'src_device_id' => $core->id,
                'src_interface_id' => $ifCoreToCore2->id,
                'dst_device_id' => $core2->id,
                'dst_interface_id' => $ifCore2ToCore->id,
                'discovery_protocol' => 'cdp',
                'confidence' => 'confirmed',
                'is_lag' => false,
                'speed_mbps' => 10000,
                'status' => 'up',
            ],
            [
                'canonical_key' => sprintf('lag:dev:%d--dev:%d', min($core->id, $nas->id), max($core->id, $nas->id)),
                'src_device_id' => $core->id,
                'src_interface_id' => $ifCoreToNas->id,
                'dst_device_id' => $nas->id,
                'dst_interface_id' => $ifNasBond->id,
                'discovery_protocol' => 'lldp',
                'confidence' => 'confirmed',
                'is_lag' => true,
                'lag_member_total' => 2,
                'lag_member_active' => 2,
                'speed_mbps' => 20000,
                'status' => 'up',
            ],
            [
                'canonical_key' => sprintf('mac_arp:dev:%d:if:%d--dev:%d', $dell->id, $ifDellToPve->id, $pve->id),
                'src_device_id' => $dell->id,
                'src_interface_id' => $ifDellToPve->id,
                'dst_device_id' => $pve->id,
                'dst_interface_id' => null,
                'discovery_protocol' => 'mac_arp',
                'confidence' => 'estimated',
                'is_lag' => false,
                'speed_mbps' => 1000,
                'status' => 'up',
            ],
        ];

        foreach ($sampleLinks as $link) {
            TopologyLink::updateOrCreate(
                ['canonical_key' => $link['canonical_key']],
                array_merge($link, ['last_seen_at' => now()])
            );
        }

        // Seed 1 realistic open alert on the offline iDRAC node
        $downDevice = $devicesByName['iDRAC-5ZS8QD3'];
        Alert::updateOrCreate(
            ['fingerprint' => 'device_down:'.$downDevice->id, 'status' => 'open'],
            [
                'device_id' => $downDevice->id,
                'severity' => 'critical',
                'rule_type' => 'device_down',
                'message' => 'อุปกรณ์ iDRAC-5ZS8QD3 (10.0.1.49) ไม่ตอบสนองต่อ ICMP Ping ติดต่อกันเกิน 2 นาที',
                'metadata' => ['ip_address' => '10.0.1.49', 'missed_pings' => 3],
                'triggered_at' => now()->subMinutes(12),
            ]
        );
    }
}
