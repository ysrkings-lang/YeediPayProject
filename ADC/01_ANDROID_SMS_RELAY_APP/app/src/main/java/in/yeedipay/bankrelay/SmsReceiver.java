package in.yeedipay.bankrelay;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.provider.Telephony;
import android.telephony.SmsMessage;

public class SmsReceiver extends BroadcastReceiver {
    @Override
    public void onReceive(Context context, Intent intent) {
        if (!Telephony.Sms.Intents.SMS_RECEIVED_ACTION.equals(intent.getAction())) return;

        SmsMessage[] messages = Telephony.Sms.Intents.getMessagesFromIntent(intent);
        if (messages == null || messages.length == 0) return;

        String sender = messages[0].getOriginatingAddress();
        StringBuilder body = new StringBuilder();
        long ts = messages[0].getTimestampMillis();
        for (SmsMessage message : messages) {
            if (message.getMessageBody() != null) body.append(message.getMessageBody());
            ts = Math.max(ts, message.getTimestampMillis());
        }

        SecurePrefs.prefs(context).edit()
                .putString("last_sender", sender == null ? "unknown" : sender)
                .apply();

        BankTransaction tx = BankSmsParser.parse(sender, body.toString(), ts);
        if (tx == null) {
            SecurePrefs.prefs(context).edit()
                    .putString("last_status", "Ignored SMS from: " + (sender == null ? "unknown" : sender))
                    .apply();
            return;
        }

        String configured = SecurePrefs.prefs(context)
                .getString("last4_" + tx.bank.toLowerCase(), "");
        String resolvedLast4 = AccountMaskResolver.resolve(configured, tx.accountLast4);
        if (resolvedLast4 == null) {
            SecurePrefs.prefs(context).edit()
                    .putString("last_status", "Rejected " + tx.bank + " alert: account mask mismatch/ambiguous")
                    .apply();
            return;
        }
        if (!resolvedLast4.equals(tx.accountLast4)) {
            tx = new BankTransaction(
                    tx.bank, tx.amount, tx.reference, resolvedLast4, tx.sender, tx.receivedAtMillis);
        }

        RelayQueue.enqueue(context, tx);
        SecurePrefs.prefs(context).edit()
                .putString("last_status", "Queued " + tx.bank + " CREDIT ₹" + tx.amount + " Ref " + tx.reference)
                .apply();
    }

}
