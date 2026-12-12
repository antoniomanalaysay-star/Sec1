# CampusConnect - Stage 1 (Prototype)

This is the first stage of the project: a **working prototype** that proves the core idea before the security, design and extra features are added in Stage 2 and the final `Sec` system.

## What works in this stage

- Create an account and sign in (username or email + password)
- Create an organization and get a 6-character join code
- Join an organization with a code
- Owner posts and deletes announcements
- Owner schedules events and meetings
- Member list with owner/member roles
- Leave an organization, remove members, edit organization details
- Profile page with password change
- Basic CSRF protection on forms and prepared SQL statements

## What is intentionally missing (added later)

- No CAPTCHA, login lockout, IP blocking or activity log
- No email verification or OTP
- No password reset via security questions
- No comments, image uploads or calendar view
- No officer permissions - only the owner can manage content
- No separate admin/security dashboard
- Secrets are stored in `config.php` inside the project folder
- Light, simple UI

## Setup with XAMPP

1. Start **Apache** and **MySQL** in XAMPP.
2. Copy this folder to `htdocs/Sec_Stage1_Prototype` if it is not there already.
3. Copy `config.sample.php` to `config.php`, then edit `config.php` with your local database user and password. `config.php` is ignored by Git and must never be committed.
4. Import the database:

   ```bash
   mysql -u root < database.sql
   ```

   Or in phpMyAdmin: create/select `campusconnect_stage1`, then import `database.sql`.

5. Open <http://localhost/Sec_Stage1_Prototype/>.

## Demo accounts

| Role   | Email                          | Password    |
|--------|--------------------------------|-------------|
| Owner  | `admin@campusconnect.test`     | `Campus123!`|
| Member | `maria@campusconnect.test`     | `Campus123!`|

The seeded organization is **IT Society** with join code **IT2026**.

## Files

```
index.php            public landing page
register.php         account creation
login.php            sign in
dashboard.php        overview after sign in
organizations.php    create / join / list organizations
organization.php     announcements, events, members, settings
announcements.php    feed across all organizations
events.php           upcoming events
profile.php          account details and password change
config.sample.php    safe configuration template (copy to config.php)
config.php           local database connection (ignored by Git)
helpers.php          shared functions and layout
style.css            light prototype theme
app.js               menu toggle and password meter
database.sql         schema + demo data
```

## Next stage

Stage 2 (`Sec_Stage2_Halfway`) keeps these features and adds the missing security and usability work. The final stage is the existing `Sec` folder.
