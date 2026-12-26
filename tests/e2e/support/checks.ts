import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

export class Checks {
    private readonly page: Page;
    private readonly label: string;

    constructor(page: Page, label: string) {
        this.page = page;
        this.label = label;
    }

    async layout(): Promise<void> {
        const problems = await this.page.evaluate(() => {
            const found: string[] = [];
            const name = (element: Element): string => `${element.tagName.toLowerCase()}.${element.className} "${(element.textContent ?? '').trim().replace(/\s+/g, ' ').slice(0, 40)}"`;
            const isShown = (element: Element): boolean => element.checkVisibility({ visibilityProperty: true, contentVisibilityAuto: true }) && element.closest('.visually-hidden, .connection') === null;
            const width = document.documentElement.clientWidth;

            if (document.documentElement.scrollWidth > width) {
                found.push(`page scrolls sideways: ${document.documentElement.scrollWidth} > ${width}`);
            }

            for (const rail of document.querySelectorAll('.rail')) {
                const box = rail.getBoundingClientRect();
                if (box.left < -1 || box.right > width + 1) {
                    found.push(`rail wider than the page: ${name(rail)}`);
                }
            }

            const texts: { element: Element; box: DOMRect }[] = [];
            const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const element = walker.currentNode.parentElement;
                if (element === null || (walker.currentNode.textContent ?? '').trim() === '' || !isShown(element)) {
                    continue;
                }
                const range = document.createRange();
                range.selectNodeContents(walker.currentNode);
                for (const box of range.getClientRects()) {
                    if (box.width < 1 || box.height < 1) {
                        continue;
                    }
                    if ((box.left < -1 || box.right > width + 1) && element.closest('.rail') === null) {
                        found.push(`text cut by the page edge: ${name(element)}`);
                    }
                    if (element.closest('.send') === null) {
                        texts.push({ element, box });
                    }
                }
            }
            for (let first = 0; first < texts.length; first++) {
                for (let second = first + 1; second < texts.length; second++) {
                    const [one, other] = [texts[first], texts[second]];
                    const across = Math.min(one.box.right, other.box.right) - Math.max(one.box.left, other.box.left);
                    const down = Math.min(one.box.bottom, other.box.bottom) - Math.max(one.box.top, other.box.top);
                    if (one.element !== other.element && across > 4 && down > 8) {
                        found.push(`text over text: ${name(one.element)} and ${name(other.element)}`);
                    }
                }
            }

            for (const element of document.querySelectorAll('body *')) {
                const style = getComputedStyle(element);
                if (isShown(element) && style.overflowX !== 'visible' && element.scrollWidth > element.clientWidth + 1 && !element.matches('input, select, main, svg, svg *, .rail')) {
                    found.push(`content cut by its box: ${name(element)}`);
                }
            }

            for (const target of document.querySelectorAll('a[href], button, input, select, textarea, summary')) {
                const area = target.closest('label') ?? target;
                const box = area.getBoundingClientRect();
                if (isShown(target) && getComputedStyle(target).pointerEvents !== 'none' && (box.width < 43.5 || box.height < 43.5)) {
                    found.push(`target of ${Math.round(box.width)}x${Math.round(box.height)}: ${name(area)}`);
                }
            }

            for (const dialog of document.querySelectorAll('dialog[open]')) {
                const box = dialog.getBoundingClientRect();
                if (box.left < 0 || box.top < 0 || box.right > width || box.bottom > window.innerHeight) {
                    found.push(`dialog out of reach: ${name(dialog)}`);
                }
            }

            for (const image of document.images) {
                if (image.complete && image.naturalWidth === 0) {
                    found.push(`broken image: ${image.src}`);
                }
            }
            for (const font of ['16px "Courier Prime"', '16px "Alfa Slab One"']) {
                if (!document.fonts.check(font)) {
                    found.push(`font not loaded: ${font}`);
                }
            }

            return [...new Set(found)];
        });

        expect(problems, this.label).toEqual([]);
    }

    async accessibility(): Promise<void> {
        const { violations } = await new AxeBuilder({ page: this.page }).analyze();
        const summary = violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => `${node.target.join(' ')} ${node.any[0]?.message ?? ''}`).slice(0, 3).join(' | ')}`);

        expect(summary, `${this.label}, axe`).toEqual([]);
    }
}
