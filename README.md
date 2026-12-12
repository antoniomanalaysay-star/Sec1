# Orgbit - Stage 2 (Halfway build)

This is the middle stage of the project: the prototype now has real security basics, officer permissions and a much stronger dark interface. It is still **not** the final system - email verification, encryption at rest, IP blocking and the full security console arrive in the last stage (`Sec`).

## What this stage adds to the prototype

- Rebranded, dark Orgbit UI with a sidebar app shell, landing page and auth screens
- CSRF tokens on every form, plus a honeypot field on login and registration
- CAPTCHA on login and registration (GD-generated image, hash stored in the session)
- Tiered login lockouts after repeated failures (3 / 6 / 9 attempts)
- Activity log table for security events (logins, failures, CAPTCHA, CSRF, resets)
- Basic admin **Security** page with counters, top failing IPs and a filterable log
- Announcement comments, with delete rules for owners, officers and authors
- Announcement image uploads (JPG/PNG/GIF/WEBP, 5 MB max, MIME checked)
- Monthly calendar for events and meetings, including end time and meeting links
- Officer permissions per organization: announcements, events, members
- Password reset through two hashed security questions (3 attempts)
- Profile page with username change, password strength meter and confirmation check
- Password policy: 9-64 characters, upper + lower + number + symbol
- Security headers and a 30-minute idle timeout
- Privacy notice page and registration consent checkbox

## What is still missing (added in the final `Sec` stage)

- Email verification codes (OTP) and a real SMTP flow
- AES-256 encryption of sensitive fields and external secret storage
- IP blocking and a read-only, richer security console
- Three security questions, stronger lockout windows and a stricter 6-minute idle timeout
- More complete CSP and production hardening

## Setup with XAMPP

1. Start **Apache** and **MySQL** in XAMPP.
2. Copy this folder to `htdocs/Sec_Stage2_Halfway` if it is not there already.
3. Copy `config.sample.php` to `config.php`, then edit `config.php` with your local database user and password. `config.php` is ignored by Git and must never be committed.
4. Import the database:

   ```bash
   mysql -u root < database.sql
   ```

   Or in phpMyAdmin: create/select `campusconnect_stage2`, then import `database.sql`.

5. Make sure `uploads/announcements/` exists and is writable by Apache.
6. Open <http://localhost/Sec_Stage2_Halfway/>.

## Demo accounts

| Role        | Email                    | Password     |
|-------------|--------------------------|--------------|
| Admin       | `admin@orgbit.test`      | `Admin123!`  |
| Club owner  | `maria@orgbit.test`      | `Member123!` |
| Officer     | `kevin@orgbit.test`      | `Member123!` |

Security-question answers for all demo accounts: **Rex** and **Blue**.

Seeded organizations:

- **IT Society** - join code `IT2026`, owned by the admin, Kevin is an officer with announcement + event permissions.
- **Debate Club** - join code `DBT2026`, owned by Maria, admin is a regular member.

## Files

```
index.php            public landing page
register.php         registration with security questions and CAPTCHA
login.php            CAPTCHA, lockout counter and logging
forgot.php           password reset via security questions
privacy.php          privacy notice used by the consent checkbox
captcha.php          GD-generated CAPTCHA image
dashboard.php        overview with stats, events, announcements, activity
organizations.php    create / join / list organizations
organization.php     stream, comments, events, members, settings
announcements.php    feed across all organizations
events.php           month calendar and event list
activities.php       organization activity feed
profile.php          account details, username and password
admin.php            basic security dashboard
config.sample.php    safe configuration template (copy to config.php)
config.php           local app config + database connection (ignored by Git)
helpers.php          shared helpers, logging, lockouts, uploads, layout
app.css              dark Orgbit-style theme
app.js               menu, password tools, CAPTCHA refresh, lockout countdown
database.sql         schema + demo data
```

## Stage progression

1. **Stage 1 - Prototype** (`Sec_Stage1_Prototype`): light UI, core features, basic CSRF.
2. **Stage 2 - Halfway** (this folder): dark UI, security basics, comments, uploads, calendar, roles.
3. **Stage 3 - Final** (`Sec`): OTP email, encryption, IP blocking, full security console and production hardening.
