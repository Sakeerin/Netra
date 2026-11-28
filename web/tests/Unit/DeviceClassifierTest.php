<?php

namespace Tests\Unit;

use App\Services\DeviceClassifier;
use PHPUnit\Framework\TestCase;

class DeviceClassifierTest extends TestCase
{
    public function test_classifies_common_noc_devices_accurately(): void
    {
        $classifier = new DeviceClassifier();

        $cisco = $classifier->classify('Cisco Catalyst C1300-24XS 10G Managed Switch');
        $this->assertSame('switch', $cisco['device_type']);
        $this->assertSame('Cisco', $cisco['vendor']);
        $this->assertSame('C1300-24XS', $cisco['model']);

        $idrac = $classifier->classify('Integrated Dell Remote Access Controller 9 (iDRAC9)');
        $this->assertSame('idrac', $idrac['device_type']);
        $this->assertSame('Dell', $idrac['vendor']);

        $pve = $classifier->classify('Linux pve 6.8.12-pve Proxmox VE 8.2');
        $this->assertSame('hypervisor', $pve['device_type']);
        $this->assertSame('Proxmox', $pve['vendor']);
    }
}
