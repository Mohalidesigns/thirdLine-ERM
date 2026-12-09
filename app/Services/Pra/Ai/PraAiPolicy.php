<?php

namespace App\Services\Pra\Ai;

use App\Models\Organization;
use App\Services\Llm\Contracts\ModuleAiPolicy;
use App\Services\Llm\EndpointResolver;
use App\Services\Llm\ModulePolicySnapshot;
use App\Services\Llm\UsageCaps;

/**
 * PRA's reading of the tenant's AI settings, plus the one rule the gateway does
 * not own: a PRA draft may only be sent to the bank's own host (ADR 0032 D4, E5).
 *
 * "Self-hosted" is decided from the resolved endpoint's host name alone:
 * `localhost`, 127.0.0.0/8, ::1, 10/8, 172.16/12, 192.168/16, or a name listed
 * in `pra.ai.self_hosted_hosts`. There is no DNS lookup, because a lookup can be
 * rebound between the check and the call. A profile that carries a unit price is
 * a metered, hosted service and is refused whatever its host looks like.
 */
class PraAiPolicy implements ModuleAiPolicy
{
    public const REFUSAL_NOT_SELF_HOSTED = 'endpoint_not_self_hosted';

    public function snapshot(int $organizationId, string $service): ModulePolicySnapshot
    {
        $org = Organization::query()->find($organizationId);
        $settings = is_array($org?->settings) ? $org->settings : [];
        $tenantEnabled = array_key_exists('pra_ai_enabled', $settings)
            ? (bool) $settings['pra_ai_enabled']
            : true;

        return new ModulePolicySnapshot(
            moduleEnabled: (bool) config('pra.ai.enabled', true),
            tenantMasterEnabled: $tenantEnabled,
            // Fail closed at the gateway too: a non-self-hosted endpoint is a
            // service that is not enabled for this deployment.
            serviceDeploymentEnabled: (bool) config("pra.ai.capabilities.{$service}", false)
                && $this->endpoint()['self_hosted'],
            tenantServiceEnabled: null,
            caps: UsageCaps::uncapped(),
            endpointProfileKey: null,
        );
    }

    /**
     * What the endpoint a PRA draft would go to looks like.
     *
     * @return array{profile: string, host: ?string, model: string, self_hosted: bool, refusal: ?string}
     */
    public function endpoint(): array
    {
        $profile = app(EndpointResolver::class)->resolve(null);
        $host = parse_url($profile->endpoint, PHP_URL_HOST);
        $host = is_string($host) ? strtolower(trim($host, '[]')) : null;

        $selfHosted = $host !== null
            && $profile->unitCostPer1kTokensMinor === null
            && $this->isSelfHostedHost($host);

        return [
            'profile' => $profile->key,
            'host' => $host,
            'model' => $profile->model,
            'self_hosted' => $selfHosted,
            'refusal' => $selfHosted ? null : self::REFUSAL_NOT_SELF_HOSTED,
        ];
    }

    private function isSelfHostedHost(string $host): bool
    {
        if ($host === 'localhost' || $host === '::1') {
            return true;
        }

        if (in_array($host, array_map('strtolower', (array) config('pra.ai.self_hosted_hosts', [])), true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        $ip = (int) ip2long($host);
        $inRange = static fn (string $from, string $to): bool => $ip >= (int) ip2long($from) && $ip <= (int) ip2long($to);

        return $inRange('127.0.0.0', '127.255.255.255')
            || $inRange('10.0.0.0', '10.255.255.255')
            || $inRange('172.16.0.0', '172.31.255.255')
            || $inRange('192.168.0.0', '192.168.255.255');
    }
}
