package in.yeedipay.dualrelay;

import android.content.Context;
import android.util.Base64;

import java.nio.charset.StandardCharsets;
import java.security.SecureRandom;

import javax.crypto.SecretKeyFactory;
import javax.crypto.spec.PBEKeySpec;

/** Local configuration-screen MPIN. The PIN itself is never stored. */
public final class MpinManager {
    public static final int MAX_ATTEMPTS = 5;
    private static final long LOCK_MS = 5 * 60_000L;
    private static final int ITERATIONS = 120_000;
    private MpinManager() {}

    public static boolean isSet(Context c) {
        return SecureStore.getSecure(c, "mpin_hash") != null && SecureStore.getSecure(c, "mpin_salt") != null;
    }

    public static boolean validFormat(String pin) { return pin != null && pin.matches("[0-9]{6}"); }

    public static void set(Context c, String pin) throws Exception {
        if (!validFormat(pin)) throw new IllegalArgumentException("MPIN must be 6 digits");
        byte[] salt = new byte[16]; new SecureRandom().nextBytes(salt);
        byte[] hash = derive(pin, salt);
        SecureStore.putSecure(c, "mpin_salt", Base64.encodeToString(salt, Base64.NO_WRAP));
        SecureStore.putSecure(c, "mpin_hash", Base64.encodeToString(hash, Base64.NO_WRAP));
        SecureStore.prefs(c).edit().putInt("mpin_failures", 0).putLong("mpin_locked_until", 0L).apply();
    }

    public static boolean verify(Context c, String pin) {
        if (isLocked(c) || !validFormat(pin)) return false;
        try {
            byte[] salt = Base64.decode(SecureStore.getSecure(c, "mpin_salt"), Base64.NO_WRAP);
            byte[] expected = Base64.decode(SecureStore.getSecure(c, "mpin_hash"), Base64.NO_WRAP);
            byte[] actual = derive(pin, salt);
            boolean ok = constantTime(expected, actual);
            if (ok) {
                SecureStore.prefs(c).edit().putInt("mpin_failures", 0).putLong("mpin_locked_until", 0L).apply();
                return true;
            }
        } catch (Exception ignored) {}
        int n = SecureStore.prefs(c).getInt("mpin_failures", 0) + 1;
        android.content.SharedPreferences.Editor e = SecureStore.prefs(c).edit().putInt("mpin_failures", n);
        if (n >= MAX_ATTEMPTS) e.putLong("mpin_locked_until", System.currentTimeMillis() + LOCK_MS).putInt("mpin_failures", 0);
        e.apply();
        return false;
    }

    public static boolean isLocked(Context c) {
        return System.currentTimeMillis() < SecureStore.prefs(c).getLong("mpin_locked_until", 0L);
    }
    public static long lockRemainingSeconds(Context c) {
        return Math.max(0L, (SecureStore.prefs(c).getLong("mpin_locked_until",0L)-System.currentTimeMillis()+999)/1000);
    }

    private static byte[] derive(String pin, byte[] salt) throws Exception {
        PBEKeySpec spec = new PBEKeySpec(pin.toCharArray(), salt, ITERATIONS, 256);
        try { return SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(spec).getEncoded(); }
        finally { spec.clearPassword(); }
    }
    private static boolean constantTime(byte[] a, byte[] b) {
        if (a == null || b == null || a.length != b.length) return false;
        int diff=0; for(int i=0;i<a.length;i++) diff |= a[i]^b[i]; return diff==0;
    }
}
