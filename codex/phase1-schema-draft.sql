-- Tier and storage accounting. Existing sizes are unknown until reconciled.
ALTER TABLE users ADD COLUMN tier text NOT NULL DEFAULT 'tier_1'
    CHECK (tier IN ('tier_1', 'tier_2', 'tier_3'));
ALTER TABLE assets ADD COLUMN size_bytes bigint CHECK (size_bytes >= 0);
CREATE TABLE tier_change_history (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    actor_id uuid REFERENCES users(id) ON DELETE SET NULL,
    old_tier text NOT NULL,
    new_tier text NOT NULL,
    changed_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX tier_change_history_user_idx ON tier_change_history (user_id, changed_at DESC);
