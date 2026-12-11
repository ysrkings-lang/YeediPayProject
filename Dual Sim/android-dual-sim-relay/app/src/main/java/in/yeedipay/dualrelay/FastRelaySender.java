package in.yeedipay.dualrelay;

import android.content.Context;
import org.json.JSONObject;
import java.io.BufferedReader;
import java.io.InputStream;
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

    public static final class SendResult {
        public final Outcome outcome;
        /** Server error + hint + short request id, or null on success. */
        public final String detail;

        SendResult(Outcome outcome, String detail) {
            this.outcome = outcome;
            this.detail = detail;
        }
    }

    private FastRelaySender() {}

    public static SendResult send(Context context, RouteConfig route, RelayEvent event) {
        try { return sendJson(context, route, event.toJson(route.phoneLabel), false); }
        catch (Exception e) {
            status(context, "Immediate upload error: " + e.getClass().getSimpleName());
            return new SendResult(Outcome.RETRY, e.getMessage());
        }
    }

    public static SendResult heartbeat(Context context, RouteConfig route) {
        if (!route.ready()) return new SendResult(Outcome.PERMANENT_FAILURE, "Route not READY (endpoint, device ID, secret, last-4)");
        try {
            JSONObject j=new JSONObject();
            j.put("is_heartbeat",true); j.put("is_test",true); j.put("phone_label",route.phoneLabel);
            j.put("sim_slot",route.slotIndex+1); j.put("bank",route.bank); j.put("account_last4",route.accountLast4);
            return sendJson(context, route, j, true);
        } catch(Exception e){
            status(context,"Heartbeat error: "+e.getClass().getSimpleName());
            return new SendResult(Outcome.RETRY, e.getMessage());
        }
    }

    private static SendResult sendJson(Context context, RouteConfig route, JSONObject json, boolean heartbeat) throws Exception {
        if (!route.ready()) return new SendResult(Outcome.PERMANENT_FAILURE, "Route not READY (endpoint, device ID, secret, last-4)");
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
        int code=c.getResponseCode();
        String responseBody=readBody(c,code);
        if(code>=200&&code<300) return new SendResult(Outcome.SUCCESS, null);
        String detail=formatServerError(responseBody, code);
        if(!heartbeat) status(context, detail);
        if(code==408||code==425||code==429||code>=500) return new SendResult(Outcome.RETRY, detail);
        return new SendResult(Outcome.PERMANENT_FAILURE, detail);
    }

    private static String readBody(HttpURLConnection c,int code){
        InputStream stream;
        try { stream = code>=400 ? c.getErrorStream() : c.getInputStream(); }
        catch(Exception e){ return ""; }
        if(stream==null) return "";
        StringBuilder sb=new StringBuilder();
        try(BufferedReader r=new BufferedReader(new InputStreamReader(stream,StandardCharsets.UTF_8))){
            String line; while((line=r.readLine())!=null) sb.append(line);
        } catch(Exception ignored){}
        return sb.toString();
    }

    private static String formatServerError(String body, int httpCode){
        if(body!=null && !body.isEmpty()){
            try{
                JSONObject j=new JSONObject(body);
                String err=j.optString("error","");
                String hint=j.optString("hint","");
                String rid=j.optString("request_id","");
                StringBuilder s=new StringBuilder();
                if(!err.isEmpty()) s.append(err);
                if(!hint.isEmpty()){
                    if(s.length()>0) s.append(" — ");
                    s.append(hint);
                }
                if(!rid.isEmpty() && rid.length()>=8){
                    s.append(" [log ").append(rid.substring(0,8)).append("]");
                }
                if(s.length()>0) return s.toString();
            } catch(Exception ignored){}
        }
        return "HTTP "+httpCode+" from server";
    }

    private static String hmac(String secret,String message)throws Exception{
        Mac m=Mac.getInstance("HmacSHA256");m.init(new SecretKeySpec(secret.getBytes(StandardCharsets.UTF_8),"HmacSHA256"));
        StringBuilder s=new StringBuilder();for(byte b:m.doFinal(message.getBytes(StandardCharsets.UTF_8)))s.append(String.format(Locale.US,"%02x",b&255));return s.toString();
    }
    private static void status(Context c,String s){SecureStore.prefs(c).edit().putString("last_status",s).apply();}
}
