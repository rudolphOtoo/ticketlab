const GSM7_CHARS = "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ ÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
const GSM7_EXTENDED = "^{}\\[~]|€";

export const DEFAULT_PAY_LATER_TEMPLATE = "{{event_title}}\nReg No: {{reg_no}}\nStatus: UNPAID\nFee Due: {{currency}} {{fee}}\nPay by {{pay_deadline}}: {{link}}\nThank you.";
export const DEFAULT_PAID_TEMPLATE = "{{event_title}}\nReg No: {{reg_no}}\nStatus: PAID\nAmount: {{currency}} {{fee}}\nPasses: {{passes}}\nView pass: {{link}}\nThank you.";
export const DEFAULT_DONATION_TEMPLATE = 'Thank you {{donor_name}} for your {{currency}} {{amount}} donation to {{event_title}}. Ref: {{reference}}.';

export const PAY_LATER_ALLOWED = ['event_title', 'reg_no', 'reference', 'currency', 'fee', 'pay_deadline', 'link'];
export const PAID_ALLOWED = ['event_title', 'reg_no', 'reference', 'currency', 'fee', 'link', 'passes'];
export const DONATION_ALLOWED = ['event_title', 'donor_name', 'amount', 'currency', 'reference'];

const chars = (value) => Array.from(value ?? '');

export function isGsm7(message) {
    for (const char of chars(message)) {
        if (GSM7_CHARS.includes(char) || GSM7_EXTENDED.includes(char)) {
            continue;
        }
        return false;
    }
    return true;
}

export function gsm7Length(message) {
    let length = 0;
    for (const char of chars(message)) {
        length += GSM7_EXTENDED.includes(char) ? 2 : 1;
    }
    return length;
}

export function summarizeSms(message) {
    const text = message ?? '';
    const encoding = isGsm7(text) ? 'GSM-7' : 'Unicode';
    const length = encoding === 'Unicode' ? chars(text).length : gsm7Length(text);
    const single = encoding === 'GSM-7' ? 160 : 70;
    const multi = encoding === 'GSM-7' ? 153 : 67;

    let segments;
    if (length === 0) {
        segments = 1;
    } else if (length <= single) {
        segments = 1;
    } else {
        segments = Math.ceil(length / multi);
    }

    const maxPerSegment = segments === 1 ? single : multi;
    const usedInLast = length === 0 ? 0 : ((length - 1) % maxPerSegment) + 1;
    const remaining = maxPerSegment - usedInLast;

    return { encoding, length, segments, remaining, maxPerSegment, maxPerMessage: single };
}

export function renderTemplate(template, values) {
    const lines = [];
    const source = (template ?? '').split(/\r\n|\r|\n/);

    for (const line of source) {
        let hadEmptyPlaceholder = false;
        const rendered = line.replace(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g, (match, key) => {
            if (!Object.prototype.hasOwnProperty.call(values, key)) {
                return match;
            }
            if (values[key] === '') {
                hadEmptyPlaceholder = true;
            }
            return String(values[key]);
        });

        const trimmed = rendered.trim();
        if (hadEmptyPlaceholder && (trimmed === '' || /^[A-Za-z ]+:\s*$/.test(trimmed))) {
            continue;
        }

        lines.push(rendered.replace(/\s+$/g, ''));
    }

    return lines.join('\n').trim();
}

export function findUnknownTokens(template, allowedKeys) {
    const allowed = new Set(allowedKeys);
    const unknown = [];
    const seen = new Set();
    const source = template ?? '';

    for (const match of source.matchAll(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g)) {
        const key = match[1];
        if (!allowed.has(key) && !seen.has(key)) {
            seen.add(key);
            unknown.push(key);
        }
    }

    return unknown;
}

export function resolvePreview({ template, defaultTemplate, values, allowedKeys }) {
    const raw = template ?? '';
    const usingDefault = raw.trim() === '';
    const effectiveTemplate = usingDefault ? defaultTemplate : raw;
    const text = renderTemplate(effectiveTemplate, values);
    const unknownTokens = findUnknownTokens(raw, allowedKeys);
    const sms = summarizeSms(text);

    return { text, usingDefault, unknownTokens, sms };
}

export function buildSampleValues({ eventTitle, regNo, reference, currency, fee, payDeadline, link, passes }) {
    return {
        event_title: eventTitle || 'Event',
        reg_no: regNo || '42KYW2SR',
        reference: reference || 'TKT-SAMPLE-001',
        currency: currency || 'GHS',
        fee: fee || '0.00',
        pay_deadline: payDeadline || '1 Jan 2027',
        link: link || 'https://example.com/tickets/TKT-SAMPLE-001',
        passes: passes || '1 pass(es)',
    };
}

export default function smsTemplatePreview(config) {
    return {
        payLater: config.payLater ?? '',
        paid: config.paid ?? '',
        donation: config.donation ?? '',
        values: config.values ?? {},
        defaults: config.defaults ?? {
            payLater: DEFAULT_PAY_LATER_TEMPLATE,
            paid: DEFAULT_PAID_TEMPLATE,
            donation: DEFAULT_DONATION_TEMPLATE,
        },
        allowed: config.allowed ?? {
            payLater: PAY_LATER_ALLOWED,
            paid: PAID_ALLOWED,
            donation: DONATION_ALLOWED,
        },
        senderId: config.senderId ?? 'GHAMSU',

        sync(refName) {
            const el = this.$refs[refName];
            if (!el) return;
            if (refName === 'payLaterTemplate') this.payLater = el.value;
            if (refName === 'paidTemplate') this.paid = el.value;
            if (refName === 'donationTemplate') this.donation = el.value;
        },

        insert(token, refName) {
            const el = this.$refs[refName];
            if (!el) return;
            const start = el.selectionStart ?? el.value.length;
            const end = el.selectionEnd ?? el.value.length;
            const value = el.value ?? '';
            el.value = value.slice(0, start) + token + value.slice(end);
            const pos = start + token.length;
            el.focus();
            el.setSelectionRange(pos, pos);
            el.dispatchEvent(new Event('input', { bubbles: true }));
            this.sync(refName);
        },

        reset(model) {
            this[model] = '';
            const refName = model === 'donation' ? 'donationTemplate' : model === 'paid' ? 'paidTemplate' : 'payLaterTemplate';
            const el = this.$refs[refName];
            if (el) {
                el.value = '';
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }
        },

        preview(model) {
            const raw = String(this[model] ?? '');
            const values = { ...this.values };
            if (model === 'payLater') delete values.passes;
            if (model === 'paid') delete values.pay_deadline;

            return resolvePreview({
                template: raw,
                defaultTemplate: this.defaults[model] ?? '',
                values,
                allowedKeys: this.allowed[model] ?? [],
            });
        },

        summary(model) {
            return summarizeSms(String(this[model] ?? ''));
        },
    };
}
