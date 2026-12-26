import type { BrowserContext } from '@playwright/test';

export class Watcher {
    private static readonly SCREENSHOT_NOISE = [/^style-src-elem blocked inline at /, /^console: Refused to apply a stylesheet because its hash, its nonce/];
    private readonly found: string[] = [];
    private webkitScreenshots = 0;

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

    discountWebkitScreenshot(): void {
        this.webkitScreenshots++;
    }

    violations(): string[] {
        const remaining = [...this.found];
        for (const noise of Watcher.SCREENSHOT_NOISE) {
            for (let count = 0; count < this.webkitScreenshots; count++) {
                const position = remaining.findIndex((violation) => noise.test(violation));
                if (position !== -1) {
                    remaining.splice(position, 1);
                }
            }
        }

        return remaining;
    }
}
