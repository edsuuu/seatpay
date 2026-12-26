import type { BrowserContext } from '@playwright/test';

export class Watcher {
    private readonly found: string[] = [];

    async watch(context: BrowserContext): Promise<void> {
        await context.exposeBinding('reportCspViolation', (_source, violation: string) => {
            this.found.push(violation);
        });
        await context.addInitScript(() => {
            document.addEventListener('securitypolicyviolation', (event) => {
                const report = (window as unknown as { reportCspViolation: (violation: string) => void }).reportCspViolation;
                report(`${event.effectiveDirective} blocked ${event.blockedURI} at ${event.documentURI}`);
            });
        });
        context.on('console', (message) => {
            if (message.type() === 'error' || /Content[ -]Security[ -]Policy|\bCSP\b/.test(message.text())) {
                this.found.push(`console: ${message.text()}`);
            }
        });
        context.on('weberror', (error) => {
            this.found.push(`page error: ${error.error().message}`);
        });
    }

    violations(): string[] {
        return [...this.found];
    }
}
