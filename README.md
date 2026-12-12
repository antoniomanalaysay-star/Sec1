# Orgbit - Final Stage

This is the final stage of the CampusConnect/Orgbit progression. It keeps the core organization features and adds the full security layer.

## Included

- OTP email verification for registration, login and password reset
- Three hashed security questions for account recovery
- AES-256-CBC encryption for sensitive fields
- Secrets stored outside the web root
- CAPTCHA, tiered lockouts and IP blocking
- Full security console with activity, OTP and security-flag views
- Announcement comments and image uploads
- Monthly event calendar and officer permissions
- Six-minute idle timeout and security headers

## Setup with XAMPP

1. Start **Apache** and **MySQL** in XAMPP.
2. Copy this folder to `htdocs/Sec_Copy` if it is not there already.
3. Create a `campusconnect_secure` folder beside `htdocs`, then copy `config.sample.php` into it as `config.php`:
   - macOS/XAMPP: `/Applications/XAMPP/campusconnect_secure/config.php`
   - Windows/XAMPP: `C:\xampp\campusconnect_secure\config.php`
4. Edit that `config.php` with your database, SMTP and AES settings. Never commit it.
5. Import your `campusconnect` database dump.
6. Make sure `uploads/announcements/` is writable by Apache.
7. Open <http://localhost/Sec_Copy/>.

The personal data transfer dump and transfer guide are intentionally excluded from Git. Keep them local.

## Security notes

- `config.php` and all real secrets stay outside the web root.
- Commit only `config.sample.php` with fake values.
- Do not upload database dumps that contain real user records.
