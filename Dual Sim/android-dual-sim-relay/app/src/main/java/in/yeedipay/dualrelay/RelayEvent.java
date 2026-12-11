package in.yeedipay.dualrelay;

import androidx.work.Data;
import org.json.JSONObject;
import java.math.BigDecimal;
import java.security.MessageDigest;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;

public final class RelayEvent {
    public final String eventId, bank, amount, reference, accountLast4, sender;
    public final long receivedAtMs;
    public final int slotIndex;
    public RelayEvent(String bank, BigDecimal amount, String reference, String last4, String sender, long ts, int slot) throws Exception {
        this.bank=bank; this.amount=amount.setScale(2, java.math.RoundingMode.HALF_UP).toPlainString();
        this.reference=reference; this.accountLast4=last4; this.sender=sender; this.receivedAtMs=ts; this.slotIndex=slot;
        this.eventId=sha256(bank+"|"+sender+"|"+reference+"|"+this.amount+"|"+last4+"|"+ts+"|"+slot);
    }
    private RelayEvent(Data d) {
        eventId=d.getString("event_id"); bank=d.getString("bank"); amount=d.getString("amount"); reference=d.getString("reference");
        accountLast4=d.getString("account_last4"); sender=d.getString("sender"); receivedAtMs=d.getLong("received_at_ms",0); slotIndex=d.getInt("slot_index",-1);
    }
    public Data toData(){return new Data.Builder().putString("event_id",eventId).putString("bank",bank).putString("amount",amount)
            .putString("reference",reference).putString("account_last4",accountLast4).putString("sender",sender)
            .putLong("received_at_ms",receivedAtMs).putInt("slot_index",slotIndex).build();}
    public static RelayEvent fromData(Data d){return new RelayEvent(d);}
    public JSONObject toJson(String phoneLabel) throws Exception {
        JSONObject j=new JSONObject(); j.put("event_id",eventId); j.put("bank",bank); j.put("channel","UPI"); j.put("amount",amount);
        j.put("reference",reference); j.put("account_last4",accountLast4); j.put("sender",sender); j.put("received_at",iso(receivedAtMs));
        j.put("is_test",false); j.put("phone_label",phoneLabel); j.put("sim_slot",slotIndex+1); return j;
    }
    private static String iso(long ms){SimpleDateFormat f=new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss.SSS'Z'", Locale.US);f.setTimeZone(TimeZone.getTimeZone("UTC"));return f.format(new Date(ms));}
    private static String sha256(String s)throws Exception{byte[] b=MessageDigest.getInstance("SHA-256").digest(s.getBytes(java.nio.charset.StandardCharsets.UTF_8));StringBuilder x=new StringBuilder();for(byte v:b)x.append(String.format(Locale.US,"%02x",v&255));return x.toString();}
}
