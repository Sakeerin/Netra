<?php

namespace App\Services;

class DeviceClassifier
{
    /**
     * Infer vendor, model, and device_type from SNMP sysDescr / sysObjectID / sysName.
     *
     * @return array{device_type: string, vendor: ?string, model: ?string}
     */
    public function classify(?string $sysDescr, ?string $sysObjectId = null, ?string $sysName = null): array
    {
        $haystack = strtolower(trim(($sysDescr ?? '').' '.($sysName ?? '').' '.($sysObjectId ?? '')));

        $vendor = null;
        $model = null;
        $deviceType = 'unknown';

        // Vendor inference
        $vendorPatterns = [
            'Cisco' => ['cisco', '.1.3.6.1.4.1.9.'],
            'Dell' => ['dell', 'idrac', 'powerconnect', 'networking x', '.1.3.6.1.4.1.674.'],
            'Aruba / HPE' => ['aruba', 'procurve', 'hewlett', 'ilo', '.1.3.6.1.4.1.14823.', '.1.3.6.1.4.1.11.'],
            'Fortinet' => ['fortigate', 'fortinet', 'fortios', '.1.3.6.1.4.1.12356.'],
            'MikroTik' => ['mikrotik', 'routeros', '.1.3.6.1.4.1.14988.'],
            'Ubiquiti' => ['ubiquiti', 'unifi', 'edgeos', '.1.3.6.1.4.1.41112.'],
            'Synology' => ['synology', 'diskstation', 'rackstation'],
            'TrueNAS / iXsystems' => ['truenas', 'freenas', 'wisenas'],
            'Proxmox' => ['proxmox', 'pve'],
            'VMware' => ['vmware', 'esxi'],
            'Lenovo' => ['lenovo', 'thinkstation', 'thinksystem'],
            'Yealink' => ['yealink'],
        ];

        foreach ($vendorPatterns as $detectedVendor => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($haystack, $kw)) {
                    $vendor = $detectedVendor;
                    break 2;
                }
            }
        }

        // Device type inference
        if (str_contains($haystack, 'idrac') || str_contains($haystack, 'ilo') || str_contains($haystack, 'ipmi')) {
            $deviceType = 'idrac';
        } elseif (str_contains($haystack, 'fortigate') || str_contains($haystack, 'palo alto') || str_contains($haystack, 'firewall') || str_contains($haystack, 'sophos')) {
            $deviceType = 'firewall';
        } elseif (str_contains($haystack, 'proxmox') || str_contains($haystack, 'esxi') || str_contains($haystack, 'vmware') || str_contains($haystack, 'hypervisor')) {
            $deviceType = 'hypervisor';
        } elseif (str_contains($haystack, 'truenas') || str_contains($haystack, 'synology') || str_contains($haystack, 'qnap') || str_contains($haystack, 'nas')) {
            $deviceType = 'nas';
        } elseif (str_contains($haystack, 'ap303') || str_contains($haystack, 'access point') || str_contains($haystack, 'instant') || str_contains($haystack, 'u6-') || str_contains($haystack, 'unifi ap')) {
            $deviceType = 'ap';
        } elseif (str_contains($haystack, 'phone') || str_contains($haystack, 'yealink') || str_contains($haystack, 'grandstream')) {
            $deviceType = 'ip_phone';
        } elseif (str_contains($haystack, 'switch') || str_contains($haystack, 'catalyst') || str_contains($haystack, 'c1300') || str_contains($haystack, 'c1200') || str_contains($haystack, 'x1026') || str_contains($haystack, 'crs3')) {
            $deviceType = 'switch';
        } elseif (str_contains($haystack, 'routeros') || str_contains($haystack, 'isr') || str_contains($haystack, 'router')) {
            $deviceType = 'router';
        } elseif (str_contains($haystack, 'linux') || str_contains($haystack, 'windows') || str_contains($haystack, 'server') || str_contains($haystack, 'thinkstation')) {
            $deviceType = 'server';
        }

        // Extract concise model hint if possible
        if ($sysDescr && preg_match('/\b(C1[23]00-[A-Z0-9-]+|X10\d{2}[A-Z]*|AP\d{3}[A-Z]*|FG-\d+[A-Z]*|PowerEdge\s+[A-Z0-9]+)\b/i', $sysDescr, $matches)) {
            $model = $matches[1];
        }

        return [
            'device_type' => $deviceType,
            'vendor' => $vendor,
            'model' => $model,
        ];
    }
}
