/**
 * Buyer-pays Paystack fee math in whole pesewas.
 * The server sends fee config so both sides use the same numbers.
 * tests/fixtures/paystack-fees.json is checked by both PHP and JS test suites.
 *
 * Display only: checkout is priced again on the server and refused if totals differ.
 */
export const DEFAULT_FEE = Object.freeze({
    basis: 9805,
    scale: 10000,
    platformFee: 0,
    rate: 0.0195,
    basisPoints: 195,
    flatFee: 0,
    cap: null,
    bearerMode: 'buyer_grossup',
});

function normalizedFee(fee = DEFAULT_FEE) {
    const scale = typeof fee.scale === 'number' ? fee.scale : 10000;
    const basisPoints = typeof fee.basisPoints === 'number'
        ? fee.basisPoints
        : (typeof fee.rate === 'number' ? Math.round(fee.rate * scale) : 195);
    const basis = typeof fee.basis === 'number' ? fee.basis : (scale - basisPoints);
    const rate = typeof fee.rate === 'number' ? fee.rate : basisPoints / scale;

    return {
        basis,
        scale,
        platformFee: Number(fee.platformFee ?? 0),
        rate,
        basisPoints,
        flatFee: Number(fee.flatFee ?? 0),
        cap: fee.cap === null || fee.cap === undefined || fee.cap === '' ? null : Number(fee.cap),
        bearerMode: fee.bearerMode ?? 'buyer_grossup',
    };
}

/**
 * @param {number} grossPesewas
 * @param {object} fee
 * @returns {number}
 */
export function expectedPaystackFeePesewas(grossPesewas, fee = DEFAULT_FEE) {
    const f = normalizedFee(fee);

    if (grossPesewas <= 0) {
        return 0;
    }

    if (f.cap !== null && f.cap <= f.flatFee) {
        return f.cap;
    }

    let amount = Math.round(grossPesewas * f.rate) + f.flatFee;

    if (f.cap !== null) {
        amount = Math.min(amount, f.cap);
    }

    return Math.max(0, amount);
}

/**
 * @param {number} netPesewas
 * @param {object} fee
 * @returns {number}
 */
export function grossPesewas(netPesewas, fee = DEFAULT_FEE) {
    const f = normalizedFee(fee);
    const chargeable = netPesewas + f.platformFee;

    if (chargeable <= 0) {
        return 0;
    }

    if (f.bearerMode !== 'buyer_grossup') {
        return chargeable;
    }

    let gross = Math.floor((chargeable * f.scale + (f.basis - 1)) / f.basis);
    let steps = 0;

    while (gross - expectedPaystackFeePesewas(gross, f) < chargeable && steps < 500) {
        gross++;
        steps++;
    }

    if (f.cap !== null && expectedPaystackFeePesewas(gross, f) === f.cap) {
        gross = chargeable + f.cap;
    }

    return gross;
}

/**
 * @param {number} netPesewas
 * @param {object} fee
 * @returns {{net: number, platformFee: number, processingFee: number, gross: number}} all in pesewas
 */
export function breakdown(netPesewas, fee = DEFAULT_FEE) {
    const f = normalizedFee(fee);
    const gross = grossPesewas(netPesewas, fee);

    if (netPesewas + f.platformFee <= 0) {
        return {
            net: netPesewas,
            platformFee: f.platformFee,
            processingFee: 0,
            gross: Math.max(0, netPesewas + f.platformFee),
        };
    }

    return {
        net: netPesewas,
        platformFee: f.platformFee,
        processingFee: f.bearerMode === 'buyer_grossup' ? gross - netPesewas - f.platformFee : 0,
        gross,
    };
}

/**
 * "1,234.50", matching PHP's number_format($amount, 2).
 *
 * @param {number} pesewas
 * @returns {string}
 */
export function formatCedis(pesewas) {
    const whole = Math.floor(pesewas / 100);
    const cents = String(Math.abs(pesewas % 100)).padStart(2, '0');

    return `${String(whole).replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${cents}`;
}
