package in.yeedipay.dualrelay;

import android.content.Context;

import java.util.Locale;

/** One physical SIM slot = one isolated YEEDIPAY receiving route. */
public final class RouteConfig {
    public final int slotIndex; // 0 = SIM1, 1 = SIM2
    public final boolean enabled;
    public final String endpoint;
    public final String phoneLabel;
    public final String deviceId;
    public final String secret;
    public final String bank;
    public final String accountLast4;

    public RouteConfig(int slotIndex, boolean enabled, String endpoint, String phoneLabel,
                       String deviceId, String secret, String bank, String accountLast4) {
        this.slotIndex = slotIndex;
        this.enabled = enabled;
        this.endpoint = clean(endpoint);
        this.phoneLabel = clean(phoneLabel);
        this.deviceId = clean(deviceId);
        this.secret = clean(secret);
        this.bank = normalizeBank(bank);
        this.accountLast4 = digits4(accountLast4);
    }

    public boolean ready() {
        return enabled && EndpointPolicy.isAllowed(endpoint) && !deviceId.isEmpty()
                && secret.length() >= 24 && !bank.isEmpty() && accountLast4.length() == 4;
    }

    public static RouteConfig load(Context c, int slot) {
        String p = "slot" + (slot + 1) + "_";
        return new RouteConfig(slot,
                SecureStore.prefs(c).getBoolean(p + "enabled", false),
                SecureStore.getSecure(c, "endpoint"),
                SecureStore.getSecure(c, "phone_label"),
                SecureStore.getSecure(c, p + "device_id"),
                SecureStore.getSecure(c, p + "secret"),
                SecureStore.getSecure(c, p + "bank"),
                SecureStore.getSecure(c, p + "last4"));
    }

    public static void save(Context c, int slot, boolean enabled, String endpoint, String phoneLabel,
                            String deviceId, String secretOrBlank, String bank, String accountLast4) throws Exception {
        String p = "slot" + (slot + 1) + "_";
        SecureStore.putSecure(c, "endpoint", clean(endpoint));
        SecureStore.putSecure(c, "phone_label", clean(phoneLabel));
        SecureStore.putSecure(c, p + "device_id", clean(deviceId));
        if (secretOrBlank != null && !secretOrBlank.trim().isEmpty()) {
            SecureStore.putSecure(c, p + "secret", secretOrBlank.trim());
        }
        SecureStore.putSecure(c, p + "bank", normalizeBank(bank));
        SecureStore.putSecure(c, p + "last4", digits4(accountLast4));
        SecureStore.prefs(c).edit().putBoolean(p + "enabled", enabled).apply();
    }

    static String normalizeBank(String b) {
        String v = clean(b).toUpperCase(Locale.ROOT).replace(" ", "");
        if (v.equals("ICICI")) return "ICICI";
        if (v.equals("INDUS") || v.equals("INDUSIND")) return "INDUSIND";
        if (v.equals("RBL") || v.equals("RBLBANK")) return "RBL";
        return "";
    }
    static String digits4(String v) {
        if (v == null) return "";
        String d = v.replaceAll("[^0-9]", "");
        return d.length() == 4 ? d : "";
    }
    static String clean(String v) { return v == null ? "" : v.trim(); }
}
