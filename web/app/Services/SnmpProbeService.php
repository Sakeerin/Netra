<?php

namespace App\Services;

use Throwable;

class SnmpProbeService
{
    private const OID_SYS_DESCR = '1.3.6.1.2.1.1.1.0';
    private const OID_SYS_OBJECT_ID = '1.3.6.1.2.1.1.2.0';
    private const OID_SYS_UPTIME = '1.3.6.1.2.1.1.3.0';
    private const OID_SYS_NAME = '1.3.6.1.2.1.1.5.0';

    public function __construct(
        private readonly DeviceClassifier $classifier
    ) {}

    /**
     * Test connectivity (ICMP/UDP + SNMP v2c/v3) and return system metadata.
     */
    public function probe(
        string $ipAddress,
        string $snmpVersion,
        int $snmpPort,
        array $credentials
    ): array {
        $start = microtime(true);

        if ($snmpVersion === 'none') {
            $ping = $this->pingHost($ipAddress);
            return [
                'reachable' => $ping['reachable'],
                'protocol' => 'icmp',
                'latency_ms' => $ping['latency_ms'],
                'sys_name' => null,
                'sys_descr' => null,
                'sys_object_id' => null,
                'sys_uptime_ticks' => null,
                'inferred' => null,
                'message' => $ping['reachable']
                    ? sprintf('ICMP Ping สำเร็จ (%.2f ms)', $ping['latency_ms'])
                    : 'ไม่สามารถติดต่ออุปกรณ์ผ่าน ICMP Ping ได้',
            ];
        }

        try {
            if ($snmpVersion === 'v2c') {
                $community = (string) ($credentials['community'] ?? 'public');
                $result = extension_loaded('snmp')
                    ? $this->probeV2cExt($ipAddress, $snmpPort, $community)
                    : $this->probeV2cNativeUdp($ipAddress, $snmpPort, $community);
            } elseif ($snmpVersion === 'v3') {
                if (! extension_loaded('snmp')) {
                    return [
                        'reachable' => false,
                        'protocol' => 'snmp_v3',
                        'latency_ms' => null,
                        'message' => 'PHP ext-snmp ไม่ได้เปิดใช้งานบนโฮสต์นี้ (รองรับใน Docker netra-web และ Go Poller)',
                    ];
                }
                $result = $this->probeV3Ext($ipAddress, $snmpPort, $credentials);
            } else {
                return [
                    'reachable' => false,
                    'protocol' => $snmpVersion,
                    'latency_ms' => null,
                    'message' => 'SNMP version ไม่รองรับ',
                ];
            }

            $latencyMs = round((microtime(true) - $start) * 1000, 2);
            $inferred = $this->classifier->classify(
                $result['sys_descr'] ?? null,
                $result['sys_object_id'] ?? null,
                $result['sys_name'] ?? null
            );

            return [
                'reachable' => true,
                'protocol' => 'snmp_'.$snmpVersion,
                'latency_ms' => $latencyMs,
                'sys_name' => $result['sys_name'],
                'sys_descr' => $result['sys_descr'],
                'sys_object_id' => $result['sys_object_id'],
                'sys_uptime_ticks' => $result['sys_uptime_ticks'],
                'inferred' => $inferred,
                'message' => sprintf('เชื่อมต่อ SNMP %s สำเร็จ (%s ms)', strtoupper($snmpVersion), $latencyMs),
            ];
        } catch (Throwable $e) {
            return [
                'reachable' => false,
                'protocol' => 'snmp_'.$snmpVersion,
                'latency_ms' => round((microtime(true) - $start) * 1000, 2),
                'sys_name' => null,
                'sys_descr' => null,
                'sys_object_id' => null,
                'sys_uptime_ticks' => null,
                'inferred' => null,
                'message' => 'เชื่อมต่อ SNMP ไม่สำเร็จ (Timeout หรือ Community/Credentials ไม่ถูกต้อง): '.$e->getMessage(),
            ];
        }
    }

    private function probeV2cExt(string $ip, int $port, string $community): array
    {
        $target = "{$ip}:{$port}";
        $timeoutUs = 2_000_000; // 2s per spec Section 9.3
        $retries = 2;

        if (function_exists('snmp_set_valueretrieval')) {
            @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        }

        $sysDescr = @snmp2_get($target, $community, self::OID_SYS_DESCR, $timeoutUs, $retries);
        if ($sysDescr === false) {
            throw new \RuntimeException("No SNMP response from {$target}");
        }

        $sysObjectId = @snmp2_get($target, $community, self::OID_SYS_OBJECT_ID, $timeoutUs, 1);
        $sysUptime = @snmp2_get($target, $community, self::OID_SYS_UPTIME, $timeoutUs, 1);
        $sysName = @snmp2_get($target, $community, self::OID_SYS_NAME, $timeoutUs, 1);

        return [
            'sys_descr' => is_string($sysDescr) ? trim($sysDescr, '" ') : null,
            'sys_object_id' => is_string($sysObjectId) ? trim($sysObjectId, '" ') : null,
            'sys_uptime_ticks' => is_numeric($sysUptime) ? (int) $sysUptime : null,
            'sys_name' => is_string($sysName) ? trim($sysName, '" ') : null,
        ];
    }

    private function probeV3Ext(string $ip, int $port, array $creds): array
    {
        $target = "{$ip}:{$port}";
        $timeoutUs = 2_000_000;
        $retries = 2;

        $secName = (string) ($creds['username'] ?? '');
        $authProto = strtoupper((string) ($creds['auth_protocol'] ?? 'SHA'));
        $authPass = (string) ($creds['auth_passphrase'] ?? '');
        $privProto = strtoupper((string) ($creds['priv_protocol'] ?? 'AES'));
        $privPass = (string) ($creds['priv_passphrase'] ?? '');
        $secLevel = (string) ($creds['security_level'] ?? ($privPass !== '' ? 'authPriv' : ($authPass !== '' ? 'authNoPriv' : 'noAuthNoPriv')));

        if (function_exists('snmp_set_valueretrieval')) {
            @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        }

        $sysDescr = @snmp3_get($target, $secName, $secLevel, $authProto, $authPass, $privProto, $privPass, self::OID_SYS_DESCR, $timeoutUs, $retries);
        if ($sysDescr === false) {
            throw new \RuntimeException("No SNMPv3 response from {$target}");
        }

        $sysObjectId = @snmp3_get($target, $secName, $secLevel, $authProto, $authPass, $privProto, $privPass, self::OID_SYS_OBJECT_ID, $timeoutUs, 1);
        $sysUptime = @snmp3_get($target, $secName, $secLevel, $authProto, $authPass, $privProto, $privPass, self::OID_SYS_UPTIME, $timeoutUs, 1);
        $sysName = @snmp3_get($target, $secName, $secLevel, $authProto, $authPass, $privProto, $privPass, self::OID_SYS_NAME, $timeoutUs, 1);

        return [
            'sys_descr' => is_string($sysDescr) ? trim($sysDescr, '" ') : null,
            'sys_object_id' => is_string($sysObjectId) ? trim($sysObjectId, '" ') : null,
            'sys_uptime_ticks' => is_numeric($sysUptime) ? (int) $sysUptime : null,
            'sys_name' => is_string($sysName) ? trim($sysName, '" ') : null,
        ];
    }

    /**
     * Pure-PHP ASN.1 BER SNMPv2c GetRequest fallback when ext-snmp is not installed.
     */
    private function probeV2cNativeUdp(string $ip, int $port, string $community): array
    {
        $oids = [
            self::OID_SYS_DESCR,
            self::OID_SYS_OBJECT_ID,
            self::OID_SYS_UPTIME,
            self::OID_SYS_NAME,
        ];

        $varbinds = '';
        foreach ($oids as $oid) {
            $encodedOid = $this->encodeOid($oid);
            $nullVal = "\x05\x00";
            $varbinds .= $this->encodeTlv(0x30, $encodedOid.$nullVal);
        }

        $varbindList = $this->encodeTlv(0x30, $varbinds);
        $requestId = random_int(1000, 999999);
        $pduBody = $this->encodeInteger($requestId)
            .$this->encodeInteger(0)
            .$this->encodeInteger(0)
            .$varbindList;
        $getRequestPdu = $this->encodeTlv(0xA0, $pduBody); // GetRequest-PDU

        $messageBody = $this->encodeInteger(1) // version = 1 (SNMPv2c)
            .$this->encodeTlv(0x04, $community)
            .$getRequestPdu;
        $packet = $this->encodeTlv(0x30, $messageBody);

        $socket = @stream_socket_client("udp://{$ip}:{$port}", $errno, $errstr, 2.0);
        if (! $socket) {
            throw new \RuntimeException("UDP socket failed ({$errno}): {$errstr}");
        }

        stream_set_timeout($socket, 2, 0);
        fwrite($socket, $packet);
        $response = fread($socket, 4096);
        fclose($socket);

        if ($response === false || $response === '') {
            throw new \RuntimeException("Timeout waiting for UDP response from {$ip}:{$port}");
        }

        $strings = [];
        $len = strlen($response);
        for ($i = 0; $i < $len - 2; $i++) {
            if (ord($response[$i]) === 0x04) {
                $strLen = ord($response[$i + 1]);
                if ($strLen > 0 && $strLen < 128 && ($i + 2 + $strLen) <= $len) {
                    $val = substr($response, $i + 2, $strLen);
                    if ($val !== $community && ctype_print($val)) {
                        $strings[] = $val;
                    }
                }
            }
        }

        return [
            'sys_descr' => $strings[0] ?? 'SNMPv2c Agent Responded',
            'sys_object_id' => null,
            'sys_uptime_ticks' => null,
            'sys_name' => $strings[1] ?? null,
        ];
    }

    private function encodeOid(string $oid): string
    {
        $parts = array_map('intval', explode('.', ltrim($oid, '.')));
        $binary = chr($parts[0] * 40 + $parts[1]);
        $count = count($parts);
        for ($i = 2; $i < $count; $i++) {
            $val = $parts[$i];
            if ($val < 128) {
                $binary .= chr($val);
            } else {
                $bytes = [];
                $bytes[] = $val & 0x7F;
                $val >>= 7;
                while ($val > 0) {
                    $bytes[] = ($val & 0x7F) | 0x80;
                    $val >>= 7;
                }
                foreach (array_reverse($bytes) as $b) {
                    $binary .= chr($b);
                }
            }
        }

        return $this->encodeTlv(0x06, $binary);
    }

    private function encodeInteger(int $value): string
    {
        $bytes = [];
        $temp = $value;
        do {
            $bytes[] = $temp & 0xFF;
            $temp >>= 8;
        } while ($temp > 0);
        if (($bytes[count($bytes) - 1] & 0x80) !== 0) {
            $bytes[] = 0x00;
        }
        $bin = '';
        foreach (array_reverse($bytes) as $b) {
            $bin .= chr($b);
        }

        return $this->encodeTlv(0x02, $bin);
    }

    private function encodeTlv(int $tag, string $value): string
    {
        $len = strlen($value);
        if ($len < 128) {
            return chr($tag).chr($len).$value;
        }
        $lenBytes = '';
        $temp = $len;
        while ($temp > 0) {
            $lenBytes = chr($temp & 0xFF).$lenBytes;
            $temp >>= 8;
        }

        return chr($tag).chr(0x80 | strlen($lenBytes)).$lenBytes.$value;
    }

    private function pingHost(string $ip): array
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return ['reachable' => false, 'latency_ms' => null];
        }

        $isWin = PHP_OS_FAMILY === 'Windows';
        $cmd = $isWin
            ? sprintf('ping -n 1 -w 1500 %s', escapeshellarg($ip))
            : sprintf('ping -c 1 -W 2 %s', escapeshellarg($ip));

        $start = microtime(true);
        $output = [];
        $exitCode = 1;
        @exec($cmd, $output, $exitCode);
        $elapsed = round((microtime(true) - $start) * 1000, 2);

        if ($exitCode === 0) {
            $joined = implode(' ', $output);
            if (preg_match('/time[=<]\s*([\d.]+)\s*ms/i', $joined, $m)) {
                $elapsed = (float) $m[1];
            }

            return ['reachable' => true, 'latency_ms' => $elapsed];
        }

        return ['reachable' => false, 'latency_ms' => null];
    }
}
