package in.yeedipay.dualrelay;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.provider.Telephony;
import android.telephony.SmsMessage;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/** CREDIT-only receiver. Raw SMS stays on the source phone and is never persisted/networked. */
public final class SmsReceiver extends BroadcastReceiver {
    private static final ExecutorService FAST=Executors.newCachedThreadPool();
    @Override public void onReceive(Context context,Intent intent){
        if(!Telephony.Sms.Intents.SMS_RECEIVED_ACTION.equals(intent.getAction()))return;
        final PendingResult pending=goAsync();
        FAST.execute(()->{
            try{process(context.getApplicationContext(),intent);}finally{pending.finish();}
        });
    }
    private static void process(Context c,Intent intent){
        int slot=SimSlotResolver.resolve(c,intent);
        if(slot<0||slot>1){status(c,"SMS ignored: SIM slot could not be proven");return;}
        RouteConfig route=RouteConfig.load(c,slot);
        if(!route.ready()){status(c,"SMS ignored: SIM"+(slot+1)+" route not READY");return;}
        SmsMessage[] msgs=Telephony.Sms.Intents.getMessagesFromIntent(intent);
        if(msgs==null||msgs.length==0)return;
        String sender=msgs[0].getOriginatingAddress(); StringBuilder raw=new StringBuilder(); long ts=0L;
        for(SmsMessage m:msgs){if(m.getMessageBody()!=null)raw.append(m.getMessageBody());ts=Math.max(ts,m.getTimestampMillis());}
        SecureStore.prefs(c).edit().putString("last_sender","SIM"+(slot+1)+": "+(sender==null?"unknown":sender)).apply();
        BankTransaction tx=BankSmsParser.parse(sender,raw.toString(),ts);
        if(tx==null){status(c,"Ignored non-credit/untrusted SMS on SIM"+(slot+1));return;}
        if(!route.bank.equals(tx.bank)){status(c,"Rejected SMS: configured bank/slot mismatch");return;}
        String last4=AccountMaskResolver.resolve(route.accountLast4,tx.accountLast4);
        if(last4==null){status(c,"Rejected "+tx.bank+" SMS: account mask mismatch");return;}
        try{
            RelayEvent event=new RelayEvent(tx.bank,tx.amount,tx.reference,last4,tx.sender,tx.receivedAtMillis,slot);
            FastRelaySender.SendResult outcome=FastRelaySender.send(c,route,event);
            if(outcome.outcome== FastRelaySender.Outcome.SUCCESS){status(c,"FAST upload OK — SIM"+(slot+1)+" "+tx.bank+" ₹"+tx.amount);return;}
            if(outcome.outcome== FastRelaySender.Outcome.RETRY){WorkScheduler.enqueueRetry(c,event);status(c,"Immediate path delayed; encrypted-safe retry scheduled");return;}
            String why=outcome.detail!=null&&!outcome.detail.isEmpty()?outcome.detail:"Server rejected (see relay log on server)";
            status(c,"Server rejected: "+why);
        }catch(Exception e){status(c,"Event build error; no data sent");}
    }
    private static void status(Context c,String s){SecureStore.prefs(c).edit().putString("last_status",s).apply();}
}
