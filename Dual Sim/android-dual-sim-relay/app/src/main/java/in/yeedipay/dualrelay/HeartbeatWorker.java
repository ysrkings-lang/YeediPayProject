package in.yeedipay.dualrelay;

import android.content.Context;
import androidx.annotation.NonNull;
import androidx.work.Worker;
import androidx.work.WorkerParameters;

public final class HeartbeatWorker extends Worker {
    private static final String REJECTED_MSG =
            "Heartbeat REJECTED by server - check device ID, secret and endpoint";

    public HeartbeatWorker(@NonNull Context c,@NonNull WorkerParameters p){super(c,p);}
    @NonNull @Override public Result doWork(){
        boolean retry=false, any=false, rejected=false;
        for(int slot=0;slot<2;slot++){
            RouteConfig r=RouteConfig.load(getApplicationContext(),slot);
            if(!r.ready())continue;
            any=true;
            FastRelaySender.SendResult o=FastRelaySender.heartbeat(getApplicationContext(),r);
            if(o.outcome== FastRelaySender.Outcome.RETRY)retry=true;
            if(o.outcome== FastRelaySender.Outcome.PERMANENT_FAILURE)rejected=true;
        }
        if(!any)return Result.success();
        if(retry && !rejected)return Result.retry();
        if(rejected){
            SecureStore.prefs(getApplicationContext()).edit()
                    .putString("last_status", REJECTED_MSG).apply();
            return Result.success();
        }
        SecureStore.prefs(getApplicationContext()).edit()
                .putLong("last_heartbeat_ok",System.currentTimeMillis())
                .putString("last_status","Heartbeat OK for configured SIM routes").apply();
        return Result.success();
    }
}
