CREATE TABLE asset_shares (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    asset_id uuid NOT NULL,
    owner_id uuid NOT NULL,
    recipient_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (asset_id, owner_id) REFERENCES assets(id, user_id) ON DELETE CASCADE,
    CHECK (owner_id <> recipient_id),
    UNIQUE (asset_id, recipient_id)
);
CREATE INDEX asset_shares_recipient_idx ON asset_shares (recipient_id, created_at DESC);
CREATE INDEX asset_shares_owner_idx ON asset_shares (owner_id);
