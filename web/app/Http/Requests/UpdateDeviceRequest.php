<?php

namespace App\Http\Requests;

use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        /** @var Device $device */
        $device = $this->route('device');

        return [
            'name' => ['required', 'string', 'max:120'],
            'ip_address' => ['nullable', 'ip', Rule::unique('devices', 'ip_address')->ignore($device?->id)],
            'mac_address' => ['nullable', 'string', 'regex:/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/'],
            'device_type' => ['required', 'string', Rule::in(Device::TYPES)],
            'vendor' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'is_managed' => ['boolean'],
            'snmp_version' => ['required', 'string', Rule::in(Device::SNMP_VERSIONS)],
            'snmp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'snmp_community' => ['nullable', 'string', 'max:120'],
            'snmp_username' => ['nullable', 'string', 'max:120'],
            'snmp_security_level' => ['nullable', Rule::in(['noAuthNoPriv', 'authNoPriv', 'authPriv'])],
            'snmp_auth_protocol' => ['nullable', Rule::in(['MD5', 'SHA', 'SHA256', 'SHA512'])],
            'snmp_auth_passphrase' => ['nullable', 'string', 'min:8', 'max:255'],
            'snmp_priv_protocol' => ['nullable', Rule::in(['DES', 'AES', 'AES192', 'AES256'])],
            'snmp_priv_passphrase' => ['nullable', 'string', 'min:8', 'max:255'],
        ];
    }
}
