import { describe, expect, it } from 'vitest';
import {
    DEFAULT_DONATION_TEMPLATE,
    DEFAULT_PAID_TEMPLATE,
    DEFAULT_PAY_LATER_TEMPLATE,
    DONATION_ALLOWED,
    PAID_ALLOWED,
    PAY_LATER_ALLOWED,
    findUnknownTokens,
    renderTemplate,
    resolvePreview,
    summarizeSms,
} from '../../resources/js/sms/template-preview.js';

describe('sms template preview', () => {
    it('substitutes placeholders and falls back to system default when blank', () => {
        const values = {
            event_title: 'Praise Summit',
            reg_no: '42KYW2SR',
            reference: 'TKT-SAMPLE-001',
            currency: 'GHS',
            fee: '51.00',
            pay_deadline: '1 Jan 2027',
            link: 'https://ticketlab.test/tickets/TKT-SAMPLE-001',
        };

        const rendered = renderTemplate('Hi {{event_title}} {{reg_no}} {{currency}} {{fee}} {{link}}', values);
        expect(rendered).toBe('Hi Praise Summit 42KYW2SR GHS 51.00 https://ticketlab.test/tickets/TKT-SAMPLE-001');

        const fallback = resolvePreview({
            template: '   \n',
            defaultTemplate: DEFAULT_PAY_LATER_TEMPLATE,
            values,
            allowedKeys: PAY_LATER_ALLOWED,
        });

        expect(fallback.usingDefault).toBe(true);
        expect(fallback.text).toContain('Praise Summit');
        expect(fallback.text).toContain('Reg No: 42KYW2SR');
        expect(fallback.text).toContain('Fee Due: GHS 51.00');
        expect(fallback.text).toContain('Pay by 1 Jan 2027: https://ticketlab.test/tickets/TKT-SAMPLE-001');
    });

    it('detects unknown tokens and flags passes in pay-later template', () => {
        expect(findUnknownTokens('Hello {{event_title}} {{foo}} {{passes}} {{foo}}', PAY_LATER_ALLOWED)).toEqual([
            'foo',
            'passes',
        ]);
        expect(findUnknownTokens('Paid {{passes}} {{reg_no}}', PAID_ALLOWED)).toEqual([]);
    });

    it('calculates GSM-7 single/multipart and extended-char doubling', () => {
        const single = summarizeSms('a'.repeat(160));
        expect(single.encoding).toBe('GSM-7');
        expect(single.length).toBe(160);
        expect(single.segments).toBe(1);

        const multipart = summarizeSms('a'.repeat(161));
        expect(multipart.encoding).toBe('GSM-7');
        expect(multipart.segments).toBe(2);
        expect(multipart.maxPerSegment).toBe(153);

        const extended = summarizeSms('€'); // GSM-7 extended, counts as 2
        expect(extended.encoding).toBe('GSM-7');
        expect(extended.length).toBe(2);
        expect(extended.segments).toBe(1);
    });

    it('calculates Unicode/emoji segment math', () => {
        const single = summarizeSms('🙂'.repeat(70));
        expect(single.encoding).toBe('Unicode');
        expect(single.length).toBe(70);
        expect(single.segments).toBe(1);

        const multipart = summarizeSms('🙂'.repeat(71));
        expect(multipart.encoding).toBe('Unicode');
        expect(multipart.length).toBe(71);
        expect(multipart.segments).toBe(2);
        expect(multipart.maxPerSegment).toBe(67);
    });

    it('renders paid default with passes sample', () => {
        const preview = resolvePreview({
            template: '',
            defaultTemplate: DEFAULT_PAID_TEMPLATE,
            values: {
                event_title: 'Praise Summit',
                reg_no: '42KYW2SR',
                reference: 'TKT-SAMPLE-001',
                currency: 'GHS',
                fee: '51.00',
                link: 'https://ticketlab.test/tickets/TKT-SAMPLE-001',
                passes: '2 pass(es)',
            },
            allowedKeys: PAID_ALLOWED,
        });
        expect(preview.text).toContain('Status: PAID');
        expect(preview.text).toContain('Passes: 2 pass(es)');
    });

    it('renders donation default and detects disallowed tokens', () => {
        const preview = resolvePreview({
            template: '',
            defaultTemplate: DEFAULT_DONATION_TEMPLATE,
            values: {
                event_title: 'Praise Summit',
                donor_name: 'Ama Mensah',
                amount: '50.00',
                currency: 'GHS',
                reference: 'DON-SAMPLE-001',
            },
            allowedKeys: DONATION_ALLOWED,
        });
        expect(preview.usingDefault).toBe(true);
        expect(preview.text).toBe('Thank you Ama Mensah for your GHS 50.00 donation to Praise Summit. Ref: DON-SAMPLE-001.');
        expect(preview.sms.segments).toBe(1);

        const longTitle = resolvePreview({
            template: '',
            defaultTemplate: DEFAULT_DONATION_TEMPLATE,
            values: {
                event_title: "CONNEXIONAL PRAYER CONFERENCE' 27",
                donor_name: 'Ama Mensah',
                amount: '50.00',
                currency: 'GHS',
                reference: 'DON-SAMPLE-001',
            },
            allowedKeys: DONATION_ALLOWED,
        });
        expect(longTitle.text).toBe("Thank you Ama Mensah for your GHS 50.00 donation to CONNEXIONAL PRAYER CONFERENCE' 27. Ref: DON-SAMPLE-001.");
        expect(longTitle.sms.segments).toBe(1);
        expect(findUnknownTokens('{{donor_name}} {{reg_no}} {{passes}}', DONATION_ALLOWED)).toEqual(['reg_no', 'passes']);
    });
});
