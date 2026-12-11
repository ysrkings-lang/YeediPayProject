package in.yeedipay.dualrelay;

import android.content.Context;
import androidx.work.*;
import java.util.concurrent.TimeUnit;

public final class WorkScheduler {
    private WorkScheduler() {}
    public static void enqueueRetry(Context c, RelayEvent e) {
        Constraints net=new Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build();
        OneTimeWorkRequest w=new OneTimeWorkRequest.Builder(UploadWorker.class)
                .setInputData(e.toData()).setConstraints(net)
                .setExpedited(OutOfQuotaPolicy.RUN_AS_NON_EXPEDITED_WORK_REQUEST)
                .setBackoffCriteria(BackoffPolicy.EXPONENTIAL,15,TimeUnit.SECONDS).build();
        WorkManager.getInstance(c).enqueueUniqueWork("yeedipay-event-"+e.eventId, ExistingWorkPolicy.KEEP,w);
    }
    public static void scheduleHeartbeat(Context c) {
        Constraints net=new Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build();
        PeriodicWorkRequest w=new PeriodicWorkRequest.Builder(HeartbeatWorker.class,15, TimeUnit.MINUTES)
                .setConstraints(net).build();
        WorkManager.getInstance(c).enqueueUniquePeriodicWork("yeedipay-dual-sim-heartbeat", ExistingPeriodicWorkPolicy.UPDATE,w);
    }
    public static void heartbeatNow(Context c) {
        Constraints net=new Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build();
        OneTimeWorkRequest w=new OneTimeWorkRequest.Builder(HeartbeatWorker.class).setConstraints(net)
                .setExpedited(OutOfQuotaPolicy.RUN_AS_NON_EXPEDITED_WORK_REQUEST).build();
        WorkManager.getInstance(c).enqueueUniqueWork("yeedipay-heartbeat-now",ExistingWorkPolicy.REPLACE,w);
    }
}
