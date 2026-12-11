package in.yeedipay.dualrelay;

import android.content.Context;
import org.json.JSONObject;
import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Locale;
import java.util.UUID;
import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;

/** Immediate network path. On transient failure callers persist the safe event to WorkManager. */
public final class FastRelaySender {
    public enum Outcome { SUCCESS, RETRY, PERMANENT_FAILURE }
    private FastRelaySender() {}

    public static Outcome send(Context context, RouteConfig route, RelayEvent event) {
        try { return sendJson(route, event.toJson(route.phoneLabel), false); }
        catch (Exception e) { status(context, "Immediate upload error: " + e.getClass().getSimpleName()); return Outcome.RETRY; }
    }

    public static Outcome heartbeat(Context context, RouteConfig route) {
        if (!route.ready()) return Outcome.PERMANENT_FAILURE;
        try {
            JSONObject j=new JSONObject();
            j.put("is_heartbeat",true); j.put("is_test",true); j.put("phone_label",route.phoneLabel);
            j.put("sim_slot",route.slotIndex+1); j.put("bank",route.bank); j.put("account_last4",route.accountLast4);
            return sendJson(route,j,true);
        } catch(Exception e){ status(context,"Heartbeat error: "+e.getClass().getSimpleName()); return Outcome.RETRY; }
    }

    private static Outcome sendJson(RouteConfig route, JSONObject json, boolean heartbeat) throws Exception {
        if (!route.ready()) return Outcome.PERMANENT_FAILURE;
        byte[] body=json.toString().getBytes(StandardCharsets.UTF_8);
        long ts=System.currentTimeMillis()/1000L;
        String nonce=UUID.randomUUID().toString().replace("-","");
        String sig=hmac(route.secret,ts+"\n"+nonce+"\n"+new String(body,StandardCharsets.UTF_8));
        HttpURLConnection c=(HttpURLConnection)new URL(route.endpoint).openConnection();
        c.setRequestMethod("POST"); c.setConnectTimeout(4000); c.setReadTimeout(4000); c.setDoOutput(true);
        c.setRequestProperty("Content-Type","application/json; charset=utf-8");
        c.setRequestProperty("X-Device-Id",route.deviceId);
        c.setRequestProperty("X-Timestamp",String.valueOf(ts));
        c.setRequestProperty("X-Nonce",nonce);
        c.setRequestProperty("X-Signature",sig);
        try(OutputStream os=c.getOutputStream()){os.write(body);}
        int code=c.getResponseCode(); consume(c,code);
        if(code>=200&&code<300)return Outcome.SUCCESS;
        if(code==408||code==425||code==429||code>=500)return Outcome.RETRY;
        return Outcome.PERMANENT_FAILURE;
    }

    private static void consume(HttpURLConnection c,int code){
        try(BufferedReader r=new BufferedReader(new InputStreamReader(code>=400?c.getErrorStream():c.getInputStream(),StandardCharsets.UTF_8))){while(r.readLine()!=null){}}
        catch(Exception ignored){}
    }
    private static String hmac(String secret,String message)throws Exception{
        Mac m=Mac.getInstance("HmacSHA256");m.init(new SecretKeySpec(secret.getBytes(StandardCharsets.UTF_8),"HmacSHA256"));
        StringBuilder s=new StringBuilder();for(byte b:m.doFinal(message.getBytes(StandardCharsets.UTF_8)))s.append(String.format(Locale.US,"%02x",b&255));return s.toString();
    }
    private static void status(Context c,String s){SecureStore.prefs(c).edit().putString("last_status",s).apply();}
}
