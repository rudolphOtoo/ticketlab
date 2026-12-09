import { describe, expect, it } from 'vitest';
import fixture from '../fixtures/paystack-fees.json';
import { breakdown, formatCedis, grossPesewas } from '../../resources/js/checkout/fees.js';

const feeFor = (group, platformFee) => ({
    basis: group.basis,
    scale: group.scale,
    platformFee,
    rate: group.rate,
    basisPoints: group.basis_points,
});

describe('browser fee formula', () => {
    it.each(fixture.cases)('net $net_pesewas + platform $platform_fee_pesewas pesewas', (row) => {
        const totals = breakdown(row.net_pesewas, feeFor(fixture, row.platform_fee_pesewas));

        expect(totals.gross).toBe(row.gross_pesewas);
        expect(totals.processingFee).toBe(row.processing_fee_pesewas);
        expect(grossPesewas(row.net_pesewas, feeFor(fixture, row.platform_fee_pesewas))).toBe(row.gross_pesewas);
    });

    it('matches custom configured rate cases', () => {
        for (const group of fixture.custom_rate_cases) {
            for (const row of group.cases) {
                const totals = breakdown(row.net_pesewas, feeFor(group, row.platform_fee_pesewas));

                expect(totals.gross).toBe(row.gross_pesewas);
                expect(totals.processingFee).toBe(row.processing_fee_pesewas);
                expect(totals.gross - Math.round(totals.gross * group.rate)).toBeGreaterThanOrEqual(
                    row.net_pesewas + row.platform_fee_pesewas,
                );
            }
        }
    });

    it('formats amounts like PHP number_format', () => {
        expect(formatCedis(0)).toBe('0.00');
        expect(formatCedis(5100)).toBe('51.00');
        expect(formatCedis(2039710)).toBe('20,397.10');
        expect(formatCedis(123456789)).toBe('1,234,567.89');
    });
});
