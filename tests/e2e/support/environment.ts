import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

export type Scene = { path: string; cookie: string | null; staff?: string; table: string };

export class Environment {
    readonly root = fileURLToPath(new URL('../../../', import.meta.url));
    readonly port: string;
    readonly database: string;

    constructor(port: string) {
        this.port = port;
        this.database = join(this.root, `storage/framework/testing/e2e-${port}.sqlite`);
    }

    scene(name: string): Scene {
        const output = execFileSync('php', ['tests/e2e/support/scene.php', name], { cwd: this.root, env: this.variables(), encoding: 'utf8' });

        return JSON.parse(output) as Scene;
    }

    variables(): NodeJS.ProcessEnv {
        return {
            ...process.env,
            APP_ENV: 'testing',
            APP_KEY: process.env.E2E_APP_KEY,
            APP_URL: `http://127.0.0.1:${this.port}`,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: this.database,
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'file',
            PHP_CLI_SERVER_WORKERS: '4',
        };
    }
}
