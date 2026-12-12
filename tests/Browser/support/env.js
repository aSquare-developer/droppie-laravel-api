// Environment for the app under test. Values from the shell win, so CI and local runs can point at
// their own database; the rest of the configuration comes from .env.
export const PORT = Number(process.env.BROWSER_TEST_PORT || 8011);
export const BASE_URL = `http://127.0.0.1:${PORT}`;

export const appEnv = {
    ...process.env,
    APP_URL: BASE_URL,
    DB_CONNECTION: 'mariadb',
    DB_HOST: process.env.DB_HOST || '127.0.0.1',
    DB_PORT: process.env.DB_PORT || '3306',
    DB_DATABASE: process.env.DB_DATABASE || 'droppie_test',
    DB_USERNAME: process.env.DB_USERNAME || 'droppie',
    DB_PASSWORD: process.env.DB_PASSWORD ?? 'secret',
    // No worker runs, so queued routes stay queued until a test finishes them.
    QUEUE_CONNECTION: 'database',
    SESSION_DRIVER: 'database',
    CACHE_STORE: 'database',
    MAIL_MAILER: 'log',
    SENTRY_LARAVEL_DSN: '',
    // Polling and page requests can overlap.
    PHP_CLI_SERVER_WORKERS: '4',
};
