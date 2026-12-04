ALTER TABLE assets ADD COLUMN display_name text CHECK (char_length(display_name) BETWEEN 1 AND 255), ADD COLUMN notes text NOT NULL DEFAULT '' CHECK (char_length(notes) <= 10000), ADD COLUMN favorite boolean NOT NULL DEFAULT false;
CREATE TABLE collections (id uuid PRIMARY KEY DEFAULT gen_random_uuid(), user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE, name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 100), UNIQUE (user_id, name), UNIQUE (id, user_id));
CREATE TABLE personal_tags (id uuid PRIMARY KEY DEFAULT gen_random_uuid(), user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE, name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 100), UNIQUE (user_id, name), UNIQUE (id, user_id));
ALTER TABLE assets ADD CONSTRAINT assets_id_owner_unique UNIQUE (id, user_id);
CREATE TABLE asset_collections (asset_id uuid NOT NULL, collection_id uuid NOT NULL, user_id uuid NOT NULL, PRIMARY KEY (asset_id, collection_id), FOREIGN KEY (asset_id, user_id) REFERENCES assets(id, user_id) ON DELETE CASCADE, FOREIGN KEY (collection_id, user_id) REFERENCES collections(id, user_id) ON DELETE CASCADE);
CREATE TABLE asset_personal_tags (asset_id uuid NOT NULL, tag_id uuid NOT NULL, user_id uuid NOT NULL, PRIMARY KEY (asset_id, tag_id), FOREIGN KEY (asset_id, user_id) REFERENCES assets(id, user_id) ON DELETE CASCADE, FOREIGN KEY (tag_id, user_id) REFERENCES personal_tags(id, user_id) ON DELETE CASCADE);
CREATE INDEX asset_collections_owner_idx ON asset_collections (user_id, collection_id);
CREATE INDEX asset_tags_owner_idx ON asset_personal_tags (user_id, tag_id);
