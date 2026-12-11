package in.yeedipay.dualrelay;

import android.net.Uri;

/** Production uses HTTPS; local Wi‑Fi testing may use HTTP to a private LAN address. */
public final class EndpointPolicy {
    private EndpointPolicy() {}

    public static boolean isAllowed(String endpoint) {
        String ep = endpoint == null ? "" : endpoint.trim();
        if (ep.startsWith("https://")) {
            return true;
        }
        if (!ep.startsWith("http://")) {
            return false;
        }
        try {
            Uri u = Uri.parse(ep);
            String host = u.getHost();
            if (host == null || host.isEmpty()) {
                return false;
            }
            if ("localhost".equalsIgnoreCase(host) || "127.0.0.1".equals(host)) {
                return true;
            }
            if (host.startsWith("192.168.") || host.startsWith("10.")) {
                return true;
            }
            if (host.startsWith("172.")) {
                String[] parts = host.split("\\.");
                if (parts.length >= 2) {
                    int second = Integer.parseInt(parts[1]);
                    return second >= 16 && second <= 31;
                }
            }
        } catch (Exception ignored) {
            return false;
        }
        return false;
    }
}
