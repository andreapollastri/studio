<?php

namespace App\Infrastructure\Cipi;

/**
 * What a recent Cipi gives an app beyond deploys, logs and .env, one case per route of cipi/api:
 * where it answers, the abilities the token needs and the first Cipi that has it. A server that is
 * older is told so quietly, by name, instead of failing.
 */
enum Feature: string
{
    case Status = 'status';
    case Health = 'health';
    case Metrics = 'metrics';
    case Previews = 'previews';
    case DeployKey = 'deploy-key';
    case Webhook = 'webhook';
    case DeployConfig = 'deploy-config';
    case EnvFile = 'env/raw';
    case PageCache = 'cache';
    case ObjectCache = 'cache/object';
    case Nginx = 'nginx';
    case Jit = 'jit';
    case PhpSettings = 'ini';
    case Octane = 'octane';
    case Certificate = 'ssl/custom';
    case Components = 'sbom';
    case Shield = 'shield';
    case WafEvents = 'waf/events';
    case Scanner = 'secscan';
    case ScannerIssues = 'secscan/issues';
    case Optimizer = 'optimizer';
    case Recovery = 'pitr';

    /** Its route: under the app, but the point-in-time recovery, which is of the server's databases. */
    public function path(string $app): string
    {
        return $this === self::Recovery ? '/dbs/pitr' : '/apps/'.rawurlencode($app).'/'.$this->value;
    }

    /** The first Cipi (cipi self-update) that answers it. */
    public function needs(): string
    {
        return match ($this) {
            self::DeployConfig => '5.0.3',
            self::Health => '5.0.0',
            self::Jit => '5.10.0',
            self::Metrics => '5.11.0',
            self::Nginx => '5.14.0',
            self::PageCache, self::Octane => '5.17.0',
            self::EnvFile => '5.19.2',
            self::ObjectCache => '5.20.0',
            self::Previews, self::Webhook => '5.24.0',
            self::Certificate => '5.25.0',
            self::Status => '5.26.0',
            self::Components => '5.29.0',
            self::DeployKey => '5.34.0',
            self::PhpSettings, self::Shield, self::WafEvents, self::Scanner, self::ScannerIssues, self::Optimizer, self::Recovery => '6.0.0',
        };
    }

    /** The token ability that reads it. */
    public function readsWith(): string
    {
        return match ($this) {
            self::Status, self::Previews, self::Jit, self::PhpSettings, self::Components => 'apps-view',
            self::Health => 'health-view',
            self::Metrics => 'metrics-view',
            self::DeployKey => 'apps-view',
            self::Webhook => 'apps-edit',
            self::DeployConfig => 'apps-deploy-config',
            self::EnvFile => 'apps-env',
            self::PageCache, self::Nginx => 'nginx-view',
            self::ObjectCache => 'services-view',
            self::Octane => 'php-view',
            self::Certificate => 'ssl-manage',
            self::Shield, self::WafEvents => 'shield-view',
            self::Scanner, self::ScannerIssues => 'secscan-view',
            self::Optimizer => 'optimizer-view',
            self::Recovery => 'dbs-view',
        };
    }

    /** The token ability that changes it. */
    public function changesWith(): string
    {
        return match ($this) {
            self::Previews => 'apps-create, apps-edit or apps-delete',
            self::Webhook, self::Jit, self::PhpSettings => 'apps-edit',
            self::Health => 'health-manage',
            self::DeployKey => 'deploy-manage',
            self::PageCache, self::Nginx => 'nginx-manage',
            self::ObjectCache => 'services-manage',
            self::Octane => 'php-manage',
            self::Shield, self::WafEvents => 'shield-manage',
            self::Scanner, self::ScannerIssues => 'secscan-manage',
            self::Optimizer => 'optimizer-manage',
            self::Recovery => 'dbs-manage',
            default => $this->readsWith(),
        };
    }

    /** The quiet note for a server that does not have it yet. */
    public function missing(): string
    {
        return __('This server does not have it yet: it needs Cipi :version or later (cipi self-update).', ['version' => $this->needs()]);
    }
}
