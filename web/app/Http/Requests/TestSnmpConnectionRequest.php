<?php

namespace App\Http\Requests;

use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TestSnmpConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'ip_address' => ['required', 'ip'],
            'snmp_version' => ['required', 'string', Rule::in(Device::SNMP_VERSIONS)],
            'snmp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'snmp_community' => ['nullable', 'string', 'max:120'],
            'snmp_username' => ['nullable', 'string', 'max:120'],
            'snmp_security_level' => ['nullable', Rule::in(['noAuthNoPriv', 'authNoPriv', 'authPriv'])],
            'snmp_auth_protocol' => ['nullable', Rule::in(['MD5', 'SHA', 'SHA256', 'SHA512'])],
            'snmp_auth_passphrase' => ['nullable', 'string', 'max:255'],
            'snmp_priv_protocol' => ['nullable', Rule::in(['DES', 'AES', 'AES192', 'AES256'])],
            'snmp_priv_passphrase' => ['nullable', 'string', 'max:255'],
        ];
    }
}
