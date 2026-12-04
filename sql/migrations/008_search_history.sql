CREATE TABLE search_history (
    user_id uuid NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    query_text text NOT NULL CHECK (char_length(query_text) BETWEEN 1 AND 1000),
    searched_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, query_text)
);
CREATE INDEX search_history_recent_idx ON search_history (user_id, searched_at DESC);
-- Preserve previously saved text searches as suggestions.
INSERT INTO search_history (user_id, query_text, searched_at)
SELECT user_id, query_text, max(created_at) FROM saved_searches GROUP BY user_id, query_text;
