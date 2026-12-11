package in.yeedipay.bankrelay;

import java.util.LinkedHashSet;
import java.util.Set;

/** Resolves a bank-SMS account mask against locally configured full last-4 values. */
public final class AccountMaskResolver {
    private AccountMaskResolver() {}

    public static String resolve(String configuredCsv, String smsDigits) {
        if (smsDigits == null) return null;
        String mask = smsDigits.replaceAll("[^0-9]", "");
        if (mask.length() != 3 && mask.length() != 4) return null;

        Set<String> configured = new LinkedHashSet<>();
        if (configuredCsv != null) {
            for (String raw : configuredCsv.split(",")) {
                String digits = raw.replaceAll("[^0-9]", "");
                if (digits.length() == 4) configured.add(digits);
            }
        }

        if (mask.length() == 4) {
            // Preserve the previous server-verified flow when no local filter is configured.
            if (configured.isEmpty()) return mask;
            return configured.contains(mask) ? mask : null;
        }

        // A 3-digit mask can never be sent to the server as account_last4.
        // Reconstruct it only when exactly one configured last-4 ends with that suffix.
        String hit = null;
        for (String last4 : configured) {
            if (!last4.endsWith(mask)) continue;
            if (hit != null && !hit.equals(last4)) return null;
            hit = last4;
        }
        return hit;
    }
}
