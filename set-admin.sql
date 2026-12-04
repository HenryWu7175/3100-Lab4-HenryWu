UPDATE users
SET role = 'admin'
WHERE lower(email) = lower('you@example.com')
  AND email_verified_at IS NOT NULL;