-- Run in Neon SQL editor (production) to apply offer migrations.
-- Safe to run once. Do not re-run.

BEGIN;

CREATE TABLE IF NOT EXISTS offers (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
    event_id BIGINT NULL REFERENCES events(id) ON DELETE SET NULL,
    code VARCHAR(255) NOT NULL,
    name VARCHAR(255) NOT NULL,
    type VARCHAR(255) NOT NULL,
    value NUMERIC(10,2) NOT NULL,
    max_uses INTEGER NULL,
    max_uses_per_user INTEGER NULL,
    uses_count INTEGER NOT NULL DEFAULT 0,
    starts_at TIMESTAMP NULL,
    ends_at TIMESTAMP NULL,
    min_order_value_pesewas INTEGER NULL,
    applicable_ticket_type_ids JSONB NULL,
    makes_free BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT offers_org_code_unique UNIQUE (organization_id, code)
);

CREATE TABLE IF NOT EXISTS offer_redemptions (
    id BIGSERIAL PRIMARY KEY,
    offer_id BIGINT NOT NULL REFERENCES offers(id) ON DELETE CASCADE,
    order_id BIGINT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
    customer_email VARCHAR(255) NOT NULL,
    redeemed_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT offer_redemptions_offer_order_unique UNIQUE (offer_id, order_id)
);

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS offer_id BIGINT NULL REFERENCES offers(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS discount_amount NUMERIC(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS original_gross_amount NUMERIC(10,2) NULL;

COMMIT;
