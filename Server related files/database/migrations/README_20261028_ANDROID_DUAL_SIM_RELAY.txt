YEEDIPAY Android Dual-SIM Relay upgrade
========================================
Do NOT hand-edit the production schema first.
Preferred upgrade command from project root:

  php tools/apply_phone_relay_schema.php

The application schema guard adds/verifies:
- bank_sms_devices.source_type
- bank_sms_devices.heartbeat_required
- bank_sms_devices.last_heartbeat_at
- Multi-QR route reservation/binding columns and indexes

This upgrade is additive. Back up the application and MySQL database before running it.
