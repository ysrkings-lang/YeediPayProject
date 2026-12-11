# Android phone reliability — Samsung / OnePlus / Oppo

For every source phone:
1. SMS permission = Allow.
2. Phone/SIM state permission = Allow (used only to resolve SIM slot; the app does not transmit phone number/IMSI/ICCID).
3. Battery = Unrestricted / Don't optimize.
4. Auto Start / Background activity = Allow when offered.
5. Keep the app out of Sleeping / Deep sleeping / Freeze lists.
6. Keep Wi-Fi or mobile data available for upload.
7. Reboot once after setup and confirm Admin heartbeat returns READY.

The phone screen may be off. The app relies on Android's SMS broadcast + WorkManager rather than keeping the display awake.

If Admin shows OFFLINE:
- open the app with MPIN;
- confirm SMS permission and SIM slot permission;
- confirm SIM1/SIM2 configuration;
- tap Battery Unrestricted;
- tap Send Heartbeat Now;
- verify internet access;
- check Android has not placed the app in a sleeping/deep-sleep category.

## Important
- Do **not** use Android **Force stop** on the relay app. Android suppresses background receivers after a force-stop until the app is opened again.
- If the MPIN is forgotten, there is intentionally no backdoor. Disable the two server device credentials, reinstall/reconfigure the app, and issue fresh Device IDs/Secrets.
