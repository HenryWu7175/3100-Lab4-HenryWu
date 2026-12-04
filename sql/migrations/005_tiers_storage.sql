ALTER TABLE users ADD COLUMN tier text NOT NULL DEFAULT 'tier_1' CHECK (tier IN ('tier_1', 'tier_2', 'tier_3'));
ALTER TABLE assets ADD COLUMN size_bytes bigint CHECK (size_bytes >= 0),
    ADD COLUMN storage_accounting_state text NOT NULL DEFAULT 'unknown' CHECK (storage_accounting_state IN ('unknown', 'reserved', 'stored', 'absent')),
    ADD CONSTRAINT assets_accounting_size_check CHECK (storage_accounting_state NOT IN ('reserved', 'stored') OR size_bytes IS NOT NULL);
CREATE TABLE tier_change_history (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    actor_id uuid REFERENCES users(id) ON DELETE SET NULL,
    old_tier text NOT NULL CHECK (old_tier IN ('tier_1', 'tier_2', 'tier_3')),
    new_tier text NOT NULL CHECK (new_tier IN ('tier_1', 'tier_2', 'tier_3')),
    changed_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX tier_change_history_user_idx ON tier_change_history (user_id, changed_at DESC);
