/**
 * What the project is made with, as Studio sends it with every turn: the agent is told in a few
 * words, and Studio's own reviewers look for what goes wrong in that kind of app. A project from a
 * Studio that does not say it is a PHP application like any other.
 */
const STACKS = {
  laravel: {
    name: 'Laravel',
    notes: (env) => [`This copy's own settings (address, database, queues) are in \`${env}\`, written by Studio and never committed.`],
    review: 'N+1 queries, missing authorization or validation, broken migrations',
    tests: ['vendor/bin/pest', 'vendor/bin/phpunit', 'php artisan test'],
  },
  symfony: {
    name: 'Symfony',
    notes: (env) => [
      `This copy's own settings (APP_ENV, DATABASE_URL, DEFAULT_URI) are in \`${env}\`, written by Studio and never committed; \`.env\` belongs to the repository and holds the defaults.`,
      'Schema changes go through a Doctrine migration (`php bin/console make:migration`, then `doctrine:migrations:migrate`), never by hand.',
    ],
    review: 'missing access control (voters, #[IsGranted]) or validation constraints, N+1 queries, entity changes without a Doctrine migration, services that are not wired',
    tests: ['php bin/phpunit', 'vendor/bin/phpunit', 'vendor/bin/pest'],
  },
  wordpress: {
    name: 'WordPress',
    notes: (env) => [
      `This copy's own settings (database, WP_HOME, salts) are in \`${env}\`, written by Studio and never committed. \`wp\` (WP-CLI) works here: use it for options, plugins, content and rewrite rules.`,
      'Work in the theme, the plugins and the mu-plugins of the repository. Never edit WordPress itself (wp-admin, wp-includes, a Composer-installed wp/) nor a third-party plugin: hook into it.',
      'Do not write a host name in the code or the content: this database is a copy, and its addresses are this preview\'s.',
    ],
    review: 'output that is not escaped (esc_html, esc_attr, esc_url, wp_kses), input that is not sanitized, missing nonces and capability checks, SQL without $wpdb->prepare, queries in a loop, assets not enqueued, strings without a text domain',
    tests: ['vendor/bin/phpunit', 'vendor/bin/pest', 'composer test'],
  },
  php: {
    name: 'PHP',
    notes: (env) => [`This copy's own settings (address, database) are in \`${env}\`, written by Studio and never committed; the pages also have them in the environment (getenv).`],
    review: 'SQL built from input, output that is not escaped, missing authorization or validation, queries in a loop',
    tests: ['vendor/bin/pest', 'vendor/bin/phpunit', 'composer test'],
  },
};

const PATHLIKE = /^[A-Za-z0-9._][A-Za-z0-9._/-]{0,119}$/;

/** @returns {{framework: string, publicDir: string|null, envFile: string}} */
export function normalizeStack(stack) {
  const framework = Object.hasOwn(STACKS, stack?.framework ?? '') ? stack.framework : 'php';
  const path = (value) => (typeof value === 'string' && PATHLIKE.test(value) && !value.split('/').includes('..') ? value : null);

  return { framework, publicDir: path(stack?.public_dir), envFile: path(stack?.env_file) ?? '.env' };
}

/** The lines about the project in the agent's context; nothing when Studio did not say what it is. */
export function stackLines(stack) {
  if (!stack) return [];
  const { name, notes } = STACKS[stack.framework];
  const served = stack.publicDir === '.' ? 'the top of the repository' : stack.publicDir ? `\`${stack.publicDir}/\`` : null;

  return [`The project is a ${name} application${served ? `, served from ${served}` : ''}. ${notes(stack.envFile).join(' ')}`];
}

export function stackReview(stack) {
  const { name, review, tests } = STACKS[stack?.framework ?? 'php'];
  return { name, review, tests };
}
