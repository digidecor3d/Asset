DigiDecor Client Desk
Version: 1.0.3

Customer account features for DigiDecor3D.

Shortcode: [ddcd_account]
The plugin creates a page at /hesab-karbari/ on activation if that slug is available.

Login screen is intentionally minimal: phone + password, with registration and OTP login links. Password recovery is revealed after a failed password login. Registration collects first name, last name, mobile number and password before SMS verification.

Configure the SMS API under Settings > DigiDecor Client Desk.

Version 1.0.3: Improved SMS provider response handling (accepts successful 2xx responses unless the response explicitly reports failure) and fixed OTP input reveal after successful send.
