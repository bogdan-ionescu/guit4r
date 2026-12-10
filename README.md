# GUIT4R

GUIT4R is a Laravel app for two-round guitar battles. Public battle pages show each take as it lands. Signed-in spectators can discuss the battle and score it after the fourth take.

## Local development

With PHP 8.3+, Composer, Node 22.12+, and PHP's SQLite extension installed:

```sh
composer install
cp -n .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve
```

Open http://localhost:8000. During frontend development, run `npm run dev` in a separate terminal for Vite's development server.

Email sign-in and signup work locally. For live Google sign-in, set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`. Set `GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback` for local development and register that exact URL with Google. Start sign-in on `localhost:8000` so Laravel receives the same session cookie on the callback. A sign-in started on `127.0.0.1:8000` uses a different cookie. New Google users choose a public username on the onboarding page after authorization.

People can sign up without an invitation and prepare their profiles while their membership is pending. Active guitarists can activate pending accounts through **Manage profile → Invitations**, the **Invite** button on a profile, or by issuing a challenge. On a fresh database, provision the first active guitarist through trusted administrative access. Set `APP_URL` to the public site URL used in share links. The default `MAIL_MAILER=log` records mail locally. Configure a delivery mailer and sender in `.env` to send real invitations and challenges. The sender can still copy an open invitation from the Invitations tab if mail delivery fails.

## Media uploads

Avatar processing requires PHP GD with JPEG, PNG, and WebP support. New avatars are resized to fit within 512 × 512 pixels. New PCM WAV uploads for battles and profile recordings are converted to MP3 using the LAME executable. Other accepted audio formats and existing recordings retain their original format.

The original avatar and WAV uploads are kept under `originals/` on the private local disk. Playback URLs serve the processed files. Public battle and recording pages offer an original WAV download when available. Replacing or deleting an avatar or deleting a standalone recording removes both copies. Completed battles retain both copies after a player deletes their profile.

Install LAME on the test and deployment hosts. The PHP web process must be able to run it. Set `MEDIA_LAME_BINARY` to an absolute executable path if `lame` is absent from the web process's PATH. After changing the setting in production, rebuild Laravel's config cache with `php artisan config:cache`.

## Tests

For manual testing, set `BATTLE_VOTING_MINUTES=1` in your local `.env` and run `php artisan config:clear`. Voting opens on the fourth take, and each battle saves its deadline at that moment. The default is 10080 minutes (seven days).

```sh
php artisan test
npx playwright install chromium
npm run test:browser
```

The browser command builds the frontend, then runs the full challenge-to-result flow in Chromium. It requires permission to launch Chromium and bind a loopback listener on port 8765. Set `BROWSER_TEST_PORT` to use another free port. Stop any running Vite dev server before running the browser tests so Laravel uses the built assets.

The browser test seeds its own accounts and uses a temporary SQLite database, media directory, and application clock. It exercises email sign-in and leaves live Google OAuth outside the test.
