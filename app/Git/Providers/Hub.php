<?php

namespace App\Git\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Hub (https://hub.web.ap.it), a private git platform on a server of one's own:
 * there is no public one, so the address is always asked. Git and the API take
 * the same access token, of the level "Git and API". Every repository lives in a
 * project and none is public; there are no pull requests yet, so there is no
 * command-line tool and no integration of Larapilot or Partitura to turn on.
 */
final class Hub extends GitProvider
{
    public function key(): string
    {
        return 'hub';
    }

    public static function name(): string
    {
        return 'Hub';
    }

    public static function defaultUrl(): string
    {
        return '';
    }

    public function cli(): ?string
    {
        return null;
    }

    public function repositoryExample(): string
    {
        return ($this->baseUrl ?: 'https://hub.example.com').'/git/project/repo.git';
    }

    public function tokenPlaceholder(): string
    {
        return 'hub_pat_…';
    }

    public function ownerLabel(): string
    {
        return __('Project');
    }

    public function hasPersonalNamespace(): bool
    {
        return false;
    }

    public function hasPublicRepositories(): bool
    {
        return false;
    }

    public function hasToolkitIntegration(): bool
    {
        return false;
    }

    /** The address git clones, /git/project/repo.git: the page of the repository has another one, which git cannot use. */
    public function repositoryPath(string $url): ?string
    {
        $path = $this->pathOf($url, $this->host());
        $root = ltrim(parse_url($this->baseUrl, PHP_URL_PATH).'/git/', '/');

        if ($path === null || ! preg_match('#\.git/?$#i', trim($url)) || stripos($path, $root) !== 0) {
            return null;
        }

        $path = substr($path, strlen($root));

        return preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', $path) ? $path : null;
    }

    /** People on Hub have a name and an e-mail address, no user name. */
    public function whoAmI(string $token): array
    {
        $user = $this->call(fn () => $this->http($token)->get('/user'), __('read the account'))['data'] ?? null;

        if (! is_array($user) || ! is_string($user['email'] ?? null)) {
            throw new RuntimeException(__(':provider did not return a user for this token.', ['provider' => $this->label()]));
        }

        return ['login' => $user['email'], 'name' => isset($user['name']) ? (string) $user['name'] : null];
    }

    /** The projects the person manages: a developer pushes to a project's repositories and creates none. */
    public function owners(string $token): array
    {
        try {
            $projects = $this->http($token)->get('/projects')->throw()->json('data');
        } catch (ConnectionException|RequestException) {
            return [];
        }

        $owners = [];

        foreach (is_array($projects) ? $projects : [] as $project) {
            if (is_array($project) && isset($project['slug']) && data_get($project, 'can.manage') === true) {
                $owners[(string) $project['slug']] = (string) ($project['name'] ?? $project['slug']);
            }
        }

        return $owners;
    }

    /** Private, whatever is asked: Hub has no other kind. */
    public function createRepository(string $token, ?string $owner, string $name, bool $private = true): array
    {
        if ($owner === null) {
            throw new RuntimeException(__('On Hub a repository belongs to a project: choose one, or create it there first.'));
        }

        $repository = $this->call(fn () => $this->http($token)->post('/projects/'.rawurlencode($owner).'/repositories', [
            'name' => $name,
            'readme' => false,
        ]), __('create the repository'))['data'] ?? null;

        if (! is_array($repository) || ! isset($repository['clone_url'])) {
            throw new RuntimeException(__(':provider did not return the new repository.', ['provider' => $this->label()]));
        }

        return [
            'full_name' => (string) $repository['full_name'],
            'clone_url' => (string) $repository['clone_url'],
            'html_url' => (string) ($repository['html_url'] ?? ''),
            'default_branch' => (string) ($repository['default_branch'] ?? 'main') ?: 'main',
        ];
    }

    /** Hub takes an address once per repository: one left behind, with a secret nobody has any more, gives way. */
    public function createPushWebhook(string $token, string $repository, string $url, string $secret, string $branch): string
    {
        $hooks = '/repositories/'.$repository.'/webhooks';

        foreach ((array) ($this->call(fn () => $this->http($token)->get($hooks), __('read the webhooks'))['data'] ?? []) as $hook) {
            if (is_array($hook) && ($hook['url'] ?? null) === $url) {
                $this->deleteWebhook($token, $repository, (string) $hook['id']);
            }
        }

        $hook = $this->call(fn () => $this->http($token)->post($hooks, ['url' => $url, 'secret' => $secret, 'branch' => $branch]), __('register the push webhook'));

        return (string) data_get($hook, 'data.id', '');
    }

    public function deleteWebhook(string $token, string $repository, string $hookId): void
    {
        try {
            $this->http($token)->delete('/repositories/'.$repository.'/webhooks/'.rawurlencode($hookId))->throw();
        } catch (ConnectionException|RequestException) {
            // A hook that is already gone is fine.
        }
    }

    /** Signed as GitHub does: the HMAC-SHA256 of the body. */
    public function verifyWebhook(Request $request, string $secret): bool
    {
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, (string) $request->header('X-Hub-Signature-256', ''));
    }

    public function webhookEvent(Request $request): WebhookEvent
    {
        return match ((string) $request->header('X-Hub-Event', '')) {
            'ping' => WebhookEvent::ping(),
            // a branch that was deleted leaves nothing to deploy
            'push' => $request->boolean('deleted') ? WebhookEvent::ignored() : WebhookEvent::push(array_filter([WebhookEvent::branchOf($request->input('ref'))])),
            default => WebhookEvent::ignored(),
        };
    }

    /** The token says who it is: Hub reads no user name. */
    public function gitUsername(): string
    {
        return 'studio';
    }

    /** Nothing reads these by itself: they are there for the agent and its scripts, which find the API at $HUB_URL/api/v1. */
    public function agentEnvironment(string $token): array
    {
        return ['HUB_TOKEN' => $token, 'HUB_URL' => $this->baseUrl];
    }

    protected function errorMessage(RequestException $e): string
    {
        // which field Hub refused, and why, rather than "and 1 more error"
        $errors = $e->response->json('errors');
        $first = is_array($errors) ? Str::of((string) (collect($errors)->flatten()->first() ?? ''))->trim()->value() : '';

        return $first !== '' ? $first : parent::errorMessage($e);
    }

    private function http(string $token): PendingRequest
    {
        if ($this->baseUrl === '') {
            throw new RuntimeException(__('Hub has no public address: say where yours is, like https://hub.example.com.'));
        }

        return $this->timeouts(Http::baseUrl($this->baseUrl.'/api/v1')->withToken($token)->acceptJson());
    }
}
