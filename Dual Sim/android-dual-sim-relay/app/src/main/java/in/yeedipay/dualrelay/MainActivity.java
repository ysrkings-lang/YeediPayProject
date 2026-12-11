package in.yeedipay.dualrelay;

import android.Manifest;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.PowerManager;
import android.provider.Settings;
import android.text.InputType;
import android.view.View;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;
import androidx.core.app.ActivityCompat;
import androidx.core.content.ContextCompat;

/** MPIN-protected configuration UI. Background SMS relay continues while UI is locked. */
public final class MainActivity extends AppCompatActivity {
    private static final int PERM_REQ=9001;
    private static final long RELOCK_AFTER_MS=60_000L;
    private boolean unlocked=false, prompting=false, built=false;
    private long stoppedAt=0L;
    private EditText endpoint, phoneLabel;
    private final EditText[] deviceId=new EditText[2], secret=new EditText[2], bank=new EditText[2], last4=new EditText[2];
    private final CheckBox[] enabled=new CheckBox[2];
    private TextView status;

    @Override protected void onCreate(Bundle b){
        super.onCreate(b);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        requestUnlock();
    }

    @Override protected void onResume(){
        super.onResume();
        if(built && stoppedAt>0 && System.currentTimeMillis()-stoppedAt>RELOCK_AFTER_MS){unlocked=false; requestUnlock();}
        if(unlocked){refreshStatus();WorkScheduler.scheduleHeartbeat(this);WorkScheduler.heartbeatNow(this);}
    }
    @Override protected void onStop(){super.onStop();stoppedAt=System.currentTimeMillis();}

    private void requestUnlock(){
        if(prompting||unlocked)return; prompting=true;
        if(!MpinManager.isSet(this)){promptCreatePin();}else{promptVerifyPin();}
    }

    private void promptCreatePin(){
        EditText p1=pinField("Create 6-digit MPIN"); EditText p2=pinField("Confirm MPIN");
        LinearLayout box=new LinearLayout(this);box.setOrientation(LinearLayout.VERTICAL);box.setPadding(40,10,40,0);box.addView(p1);box.addView(p2);
        AlertDialog d=new AlertDialog.Builder(this).setTitle("Secure YEEDIPAY Relay")
                .setMessage("Create an MPIN. This protects configuration only; the background bank SMS relay remains active.")
                .setView(box).setCancelable(false).setPositiveButton("Create",null).setNegativeButton("Exit",(x,w)->finish()).create();
        d.setOnShowListener(x->d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v->{
            String a=p1.getText().toString(), b=p2.getText().toString();
            if(!a.equals(b)||!MpinManager.validFormat(a)){toast("MPIN must be matching 6 digits");return;}
            try{MpinManager.set(this,a);d.dismiss();prompting=false;unlock();}catch(Exception e){toast("Could not securely create MPIN");}
        }));d.show();
    }

    private void promptVerifyPin(){
        if(MpinManager.isLocked(this)){
            prompting=false;
            new AlertDialog.Builder(this).setTitle("Temporarily locked")
                    .setMessage("Too many wrong MPIN attempts. Try again after "+MpinManager.lockRemainingSeconds(this)+" seconds.")
                    .setCancelable(false).setPositiveButton("Exit",(d,w)->finish()).show();return;
        }
        EditText p=pinField("6-digit MPIN");
        AlertDialog d=new AlertDialog.Builder(this).setTitle("Enter MPIN").setView(p).setCancelable(false)
                .setPositiveButton("Open",null).setNegativeButton("Exit",(x,w)->finish()).create();
        d.setOnShowListener(x->d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v->{
            if(MpinManager.verify(this,p.getText().toString())){d.dismiss();prompting=false;unlock();}
            else if(MpinManager.isLocked(this)){d.dismiss();prompting=false;requestUnlock();}
            else{p.setText("");p.setError("Wrong MPIN");}
        }));d.show();
    }

    private EditText pinField(String hint){EditText e=new EditText(this);e.setHint(hint);e.setInputType(InputType.TYPE_CLASS_NUMBER|InputType.TYPE_NUMBER_VARIATION_PASSWORD);return e;}
    private void unlock(){unlocked=true;if(!built)buildUi();refreshStatus();WorkScheduler.scheduleHeartbeat(this);WorkScheduler.heartbeatNow(this);}

    private void buildUi(){
        built=true; ScrollView sv=new ScrollView(this); LinearLayout root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setPadding(28,24,28,36);sv.addView(root);
        title(root,"YEEDIPAY Dual‑SIM Bank Relay",26); text(root,"One phone = SIM‑1 route + SIM‑2 route. CREDIT metadata only; raw SMS/OTP digits never leave this phone.");
        status=text(root,"Status loading…");
        endpoint=input(root,"HTTPS endpoint — e.g. https://test.yeedipay.in/api/bank-relay/webhook_bank_sms.php",InputType.TYPE_TEXT_VARIATION_URI);
        phoneLabel=input(root,"Phone label — e.g. PHONE-01",InputType.TYPE_CLASS_TEXT);
        endpoint.setText(value(SecureStore.getSecure(this,"endpoint")));
        phoneLabel.setText(value(SecureStore.getSecure(this,"phone_label")));
        for(int slot=0;slot<2;slot++)addRouteSection(root,slot);
        Button save=button(root,"SAVE BOTH SIM ROUTES"); save.setOnClickListener(v->saveAll());
        Button perm=button(root,"ALLOW SMS + SIM SLOT PERMISSIONS");perm.setOnClickListener(v->requestPermissionsSafe());
        Button battery=button(root,"SET BATTERY TO UNRESTRICTED / DON'T OPTIMIZE");battery.setOnClickListener(v->requestBatteryExemption());
        Button hb=button(root,"SEND HEARTBEAT NOW");hb.setOnClickListener(v->{if(saveAll()){WorkScheduler.heartbeatNow(this);toast("Heartbeat queued");}});
        Button lock=button(root,"LOCK APP NOW");lock.setOnClickListener(v->{unlocked=false;requestUnlock();});
        text(root,"Operational rule: keep SMS permission allowed, mobile data/Wi‑Fi available, and battery mode Unrestricted. Samsung/OnePlus/Oppo may also require Auto Start / Allow background activity. The relay does not depend on the screen staying on.");
        setContentView(sv);
    }

    private void addRouteSection(LinearLayout root,int slot){
        title(root,"SIM‑"+(slot+1)+" / QR Route "+(slot+1),20);
        enabled[slot]=new CheckBox(this);enabled[slot].setText("Enable this SIM route");root.addView(enabled[slot]);
        deviceId[slot]=input(root,"Device ID from YEEDIPAY Admin",InputType.TYPE_CLASS_TEXT);
        secret[slot]=input(root,"Device Secret — leave blank after first save",InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_VARIATION_PASSWORD);
        bank[slot]=input(root,"Bank: ICICI / INDUSIND / RBL",InputType.TYPE_CLASS_TEXT);
        last4[slot]=input(root,"Receiving account last 4 digits",InputType.TYPE_CLASS_NUMBER);
        RouteConfig r=RouteConfig.load(this,slot);enabled[slot].setChecked(r.enabled);deviceId[slot].setText(r.deviceId);bank[slot].setText(r.bank);last4[slot].setText(r.accountLast4);
        secret[slot].setHint(r.secret.isEmpty()?"Device Secret required":"Secret stored securely — leave blank to keep");
    }

    private boolean saveAll(){
        String ep=endpoint.getText().toString().trim();String pl=phoneLabel.getText().toString().trim();
        if(!EndpointPolicy.isAllowed(ep)){toast("Use HTTPS (live) or http://your-PC-LAN-IP:8080/.../webhook_bank_sms.php");return false;}
        if(pl.isEmpty()){toast("Phone label required");return false;}
        try{
            for(int slot=0;slot<2;slot++){
                String sec=secret[slot].getText().toString().trim();
                String existing=RouteConfig.load(this,slot).secret;
                if(enabled[slot].isChecked() && sec.isEmpty() && existing.isEmpty()){toast("SIM"+(slot+1)+" secret required first time");return false;}
                if(enabled[slot].isChecked() && RouteConfig.normalizeBank(bank[slot].getText().toString()).isEmpty()){toast("SIM"+(slot+1)+" bank must be ICICI, INDUSIND or RBL");return false;}
                if(enabled[slot].isChecked() && RouteConfig.digits4(last4[slot].getText().toString()).length()!=4){toast("SIM"+(slot+1)+" account last4 required");return false;}
                RouteConfig.save(this,slot,enabled[slot].isChecked(),ep,pl,deviceId[slot].getText().toString(),sec,bank[slot].getText().toString(),last4[slot].getText().toString());
                secret[slot].setText("");
            }
            WorkScheduler.scheduleHeartbeat(this);WorkScheduler.heartbeatNow(this);toast("Saved securely; heartbeat queued");refreshStatus();return true;
        }catch(Exception e){toast("Secure save failed: "+e.getClass().getSimpleName());return false;}
    }

    private void requestPermissionsSafe(){
        java.util.ArrayList<String> p=new java.util.ArrayList<>();
        if(ContextCompat.checkSelfPermission(this,Manifest.permission.RECEIVE_SMS)!=PackageManager.PERMISSION_GRANTED)p.add(Manifest.permission.RECEIVE_SMS);
        if(ContextCompat.checkSelfPermission(this,Manifest.permission.READ_PHONE_STATE)!=PackageManager.PERMISSION_GRANTED)p.add(Manifest.permission.READ_PHONE_STATE);
        if(p.isEmpty()){toast("SMS and SIM-slot permissions already allowed");return;}
        ActivityCompat.requestPermissions(this,p.toArray(new String[0]),PERM_REQ);
    }

    private void requestBatteryExemption(){
        if(Build.VERSION.SDK_INT<Build.VERSION_CODES.M)return;
        PowerManager pm=(PowerManager)getSystemService(POWER_SERVICE);
        if(pm!=null&&pm.isIgnoringBatteryOptimizations(getPackageName())){toast("Battery optimization already unrestricted");return;}
        try{
            Intent i=new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:"+getPackageName()));startActivity(i);
        }catch(Exception e){startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS));}
    }

    @Override public void onRequestPermissionsResult(int requestCode,String[] permissions,int[] results){super.onRequestPermissionsResult(requestCode,permissions,results);if(requestCode==PERM_REQ){refreshStatus();WorkScheduler.heartbeatNow(this);}}

    private void refreshStatus(){
        if(status==null)return; boolean sms=ContextCompat.checkSelfPermission(this,Manifest.permission.RECEIVE_SMS)==PackageManager.PERMISSION_GRANTED;
        boolean phone=ContextCompat.checkSelfPermission(this,Manifest.permission.READ_PHONE_STATE)==PackageManager.PERMISSION_GRANTED;
        boolean unrestricted=false;if(Build.VERSION.SDK_INT>=23){PowerManager pm=(PowerManager)getSystemService(POWER_SERVICE);unrestricted=pm!=null&&pm.isIgnoringBatteryOptimizations(getPackageName());}
        RouteConfig a=RouteConfig.load(this,0),b=RouteConfig.load(this,1);String last=SecureStore.prefs(this).getString("last_status","No bank event yet");
        long hb=SecureStore.prefs(this).getLong("last_heartbeat_ok",0);String hbText=hb==0?"not confirmed yet":new java.text.SimpleDateFormat("dd-MMM HH:mm:ss",java.util.Locale.getDefault()).format(new java.util.Date(hb));
        status.setText("SMS: "+(sms?"ALLOWED":"DENIED")+" | SIM slot access: "+(phone?"ALLOWED":"LIMITED")+" | Battery: "+(unrestricted?"UNRESTRICTED":"OPTIMIZED")+
                "\nSIM1: "+(a.ready()?"READY":"NOT READY")+" | SIM2: "+(b.ready()?"READY":"NOT READY")+"\nLast heartbeat: "+hbText+"\nLast: "+last);
    }

    private EditText input(LinearLayout root,String hint,int type){EditText e=new EditText(this);e.setHint(hint);e.setInputType(type);e.setSingleLine(true);root.addView(e,new LinearLayout.LayoutParams(-1,-2));return e;}
    private Button button(LinearLayout root,String label){Button b=new Button(this);b.setText(label);LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(-1,-2);lp.topMargin=10;root.addView(b,lp);return b;}
    private TextView text(LinearLayout root,String v){TextView t=new TextView(this);t.setText(v);t.setTextSize(15);t.setPadding(0,8,0,8);root.addView(t);return t;}
    private void title(LinearLayout root,String v,int size){TextView t=text(root,v);t.setTextSize(size);t.setTypeface(null,android.graphics.Typeface.BOLD);}
    private static String value(String s){return s==null?"":s;}
    private void toast(String s){Toast.makeText(this,s,Toast.LENGTH_SHORT).show();}
}
