---
"keel-defaults": patch
---

Security: with Login Answers on, a failed sign-in for an account that doesn't exist now takes about as long as one for a real account, so response time no longer tells visitors which usernames and email addresses have accounts. This also evens out sign-ins through XML-RPC and login forms built on `wp_signon()`, such as WooCommerce My Account. Password reset requests still answer a little faster for accounts that don't exist.
