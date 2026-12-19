CREATE TABLE items (
    id          uuid         PRIMARY KEY DEFAULT gen_random_uuid(),
    name        varchar(100) NOT NULL CHECK (char_length(btrim(name)) BETWEEN 1 AND 100),
    description text         CHECK (description IS NULL OR char_length(description) <= 1000),
    created_at  timestamptz  NOT NULL DEFAULT now(),
    updated_at  timestamptz  NOT NULL DEFAULT now()
);

-- Supports keyset pagination: ORDER BY created_at DESC, id DESC
CREATE INDEX items_created_at_id_idx ON items (created_at DESC, id DESC);
