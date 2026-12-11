package in.yeedipay.dualrelay;

import android.Manifest;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.telephony.SubscriptionInfo;
import android.telephony.SubscriptionManager;

import androidx.core.content.ContextCompat;

/** Resolves the physical SIM slot without reading phone number, IMSI or ICCID. */
public final class SimSlotResolver {
    private static final String[] SLOT_KEYS = {
            "android.telephony.extra.SLOT_INDEX", "slot", "slot_id", "slotId", "simSlot", "simslot", "phone", "phoneId"
    };
    private static final String[] SUB_KEYS = {
            "android.telephony.extra.SUBSCRIPTION_INDEX", "subscription", "subscription_id", "subId"
    };
    private SimSlotResolver() {}

    public static int resolve(Context context, Intent intent) {
        if (intent == null) return -1;
        for (String k : SLOT_KEYS) {
            int v = intExtra(intent, k);
            if (v == 0 || v == 1) return v;
            if (v == 2 && (k.equals("slot") || k.equals("slot_id"))) return 1; // some OEMs are 1-based
        }
        int subId = -1;
        for (String k : SUB_KEYS) { int v=intExtra(intent,k); if(v>=0){subId=v;break;} }
        if (subId >= 0 && ContextCompat.checkSelfPermission(context, Manifest.permission.READ_PHONE_STATE) == PackageManager.PERMISSION_GRANTED) {
            try {
                SubscriptionInfo info = SubscriptionManager.from(context).getActiveSubscriptionInfo(subId);
                if (info != null && (info.getSimSlotIndex() == 0 || info.getSimSlotIndex() == 1)) return info.getSimSlotIndex();
            } catch (SecurityException ignored) {}
        }
        return -1; // fail closed; never guess the route
    }

    private static int intExtra(Intent i, String key) {
        try {
            Object o=i.getExtras()==null?null:i.getExtras().get(key);
            if(o instanceof Integer) return (Integer)o;
            if(o instanceof Long) return ((Long)o).intValue();
            if(o instanceof String) return Integer.parseInt((String)o);
        } catch(Exception ignored){}
        return -1;
    }
}
