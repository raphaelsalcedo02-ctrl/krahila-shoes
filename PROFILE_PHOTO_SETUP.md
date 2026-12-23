# Private customer photos

Use database/migrations/20261223_private_avatars_review.sql for fresh installations. It ends in ROLLBACK. Review existing policies, storage access and profile grants before authorizing a staging migration. The earlier public-bucket migration is superseded and must not be run alongside this version.

The application stores a random basename in profiles.avatar_url. It uploads to a private profile-avatars bucket under the authenticated user ID. The customer-only avatar.php endpoint reads the signed-in profile and uses that user's session token to stream the image. Initials remain available without the migration. Accepted images are JPEG, PNG and WebP up to 2 MiB and 4096 pixels per side.

Verify upload, replacement, removal, cross-account denial and logout in staging. A failed profile update after upload can leave an unreferenced private object. Review orphaned objects manually without deleting referenced files. No public bucket, service role key or new profile row policy is required.
