package in.yeedipay.dualrelay;

import android.content.Context;
import androidx.annotation.NonNull;
import androidx.work.Worker;
import androidx.work.WorkerParameters;

public final class UploadWorker extends Worker {
    public UploadWorker(@NonNull Context c,@NonNull WorkerParameters p){super(c,p);}
    @NonNull @Override public Result doWork(){
        RelayEvent e=RelayEvent.fromData(getInputData());
        if(e.slotIndex<0||e.slotIndex>1)return Result.failure();
        RouteConfig r=RouteConfig.load(getApplicationContext(),e.slotIndex);
        FastRelaySender.Outcome o=FastRelaySender.send(getApplicationContext(),r,e);
        if(o== FastRelaySender.Outcome.SUCCESS){status("Uploaded "+e.bank+" ₹"+e.amount+" Ref "+e.reference);return Result.success();}
        if(o== FastRelaySender.Outcome.RETRY){status("Network/server delay; secure retry queued");return Result.retry();}
        status("Event rejected/config invalid; manual check required");return Result.failure();
    }
    private void status(String s){SecureStore.prefs(getApplicationContext()).edit().putString("last_status",s).apply();}
}
