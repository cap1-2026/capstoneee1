# 🚀 PADFINDER - QUICK SETUP GUIDE

## ⚡ IMMEDIATE SETUP (5 Minutes)

### **Step 1: Secure MySQL Database**
```sql
-- Option A: Set root password (Run in MySQL/phpMyAdmin)
ALTER USER 'root'@'localhost' IDENTIFIED BY 'YourStrongPassword123!';
FLUSH PRIVILEGES;
```

Then update `config.php` line 12:
```php
'password' => 'YourStrongPassword123!',
```

### **Step 2: Generate JWT Secret**
Edit `config.php` line 41 and replace with a random string:
```php
define('JWT_SECRET', 'paste_random_64_char_string_here');
```

Generate random string at: https://randomkeygen.com/ (use "CodeIgniter Encryption Keys")

### **Step 3: Test Registration**
1. Open browser: `http://localhost:8081/register/tenant`
2. Fill form with:
   - Email: test@example.com
   - Password: TestPass123 (must have uppercase, lowercase, number)
3. Click "Create Account"
4. Should see confirmation page, then redirect to login

### **Step 4: Test Login**
1. Go to: `http://localhost:8081/login/tenant`
2. Login with credentials from Step 3
3. Should receive JWT token and redirect to dashboard

---

## 🛡️ SECURITY VERIFICATION

### **Test Password Requirements:**
Try registering with weak passwords - should be rejected:
- ❌ "test" (too short)
- ❌ "testtest" (no uppercase or number)
- ❌ "TestTest" (no number)
- ✅ "TestPass123" (valid)

### **Test Rate Limiting:**
Try registering 10+ times quickly - should see "Too many requests"

### **Test Email Validation:**
- ✅ test@gmail.com
- ✅ user@company.com
- ✅ john.doe@university.edu
- ❌ invalid-email
- ❌ @nouser.com

---

## 📁 FILE PERMISSIONS (Linux/Mac)

```bash
cd /path/to/Caps
chmod 600 config.php              # Only owner can read/write
chmod 644 *.php                   # Everyone can read, owner can write
chmod 755 uploads/                # Directory access
chmod 644 uploads/*               # Uploaded files
```

For Windows (via Command Prompt as Administrator):
```cmd
icacls config.php /grant:r "%USERNAME%:(R,W)"
icacls *.php /grant Everyone:(R)
```

---

## 🔧 TROUBLESHOOTING

### **Problem: "Database connection failed"**
**Solution:**
1. Check MySQL is running: `tasklist | findstr mysql`
2. Verify port in `config.php` matches MySQL port (3307 or 3306)
3. Check credentials in `config.php`

### **Problem: "Call to undefined function password_verify"**
**Solution:** Enable PHP password extension in php.ini:
```ini
extension=password
```

### **Problem: "Headers already sent"**
**Solution:**
1. Check no whitespace before `<?php` tags
2. Save PHP files as UTF-8 without BOM
3. Check no output before headers in db.php

### **Problem: "Token expired" immediately**
**Solution:** Check server timezone in `config.php`:
```php
date_default_timezone_set('UTC');
```

### **Problem: CORS errors in browser**
**Solution:**
1. Check your app's URL is in `ALLOWED_ORIGINS` in config.php
2. Restart Apache after config changes
3. Clear browser cache

---

## ✅ POST-SETUP CHECKLIST

- [ ] MySQL password set
- [ ] JWT secret changed
- [ ] Registration works with strong password
- [ ] Login returns token
- [ ] Rate limiting tested
- [ ] Uploaded `config.php` added to `.gitignore`
- [ ] File permissions set (Linux/Mac)
- [ ] Apache restarted
- [ ] Expo app restarted

---

## 🎯 NEXT STEPS

1. **Update Other API Endpoints:**
   - Add authentication to `get_properties.php`, `get_bookings.php`, etc.
   - Use `requireAuth()` function from `auth.php`

2. **Frontend Integration:**
   - Store JWT token in AsyncStorage
   - Add Authorization header to all API requests
   - Handle token expiration

3. **Production Deployment:**
   - Enable HTTPS
   - Create restricted DB user (not root)
   - Set production domain in `ALLOWED_ORIGINS`
   - Move `config.php` outside web root

---

## 📚 DOCUMENTATION

- **Security Report:** `SECURITY_FIXES_REPORT.md`
- **API Configuration:** `config.php`
- **Security Functions:** `security.php` (inline documentation)
- **Authentication:** `auth.php` (inline documentation)

---

## 🆘 NEED HELP?

**Common Issues:**
1. Read error.log: `tail -f error.log` (Linux/Mac) or open in notepad (Windows)
2. Check Apache error log: usually in `xampp/apache/logs/error.log`
3. Check browser console for frontend errors
4. Test backend directly with curl:
   ```bash
   curl -X POST http://localhost/Caps/test_db.php
   ```

**Reset Everything:**
```bash
# Delete tracking files
rm login_attempts.json rate_limit.json error.log registration_log.txt

# Test connection
curl http://localhost/Caps/test_db.php
```

---

**✨ Setup Complete! Your system is now secure and ready to use!** 🎉
