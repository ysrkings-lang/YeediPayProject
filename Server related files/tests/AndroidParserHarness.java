import in.yeedipay.dualrelay.*;
public final class AndroidParserHarness {
  public static void main(String[] args) {
    BankTransaction t=BankSmsParser.parse("AD-ICICIB","INR 1,000.00 credited to Account XX270. UPI Ref No 123456789012",System.currentTimeMillis());
    if(t==null || !"ICICI".equals(t.bank) || !"270".equals(t.accountLast4) || !"123456789012".equals(t.reference)) throw new RuntimeException("credit parse failed");
    if(!"1270".equals(AccountMaskResolver.resolve("1270","270"))) throw new RuntimeException("3 digit mask resolution failed");
    if(AccountMaskResolver.resolve("1270,2270","270")!=null) throw new RuntimeException("ambiguous mask not rejected");
    if(BankSmsParser.parse("AD-ICICIB","OTP 123456 for your transaction",System.currentTimeMillis())!=null) throw new RuntimeException("OTP not rejected");
    if(BankSmsParser.parse("AD-ICICIB","INR 1000 debited from Account XX1270 UPI Ref No 123456789012",System.currentTimeMillis())!=null) throw new RuntimeException("debit not rejected");
    System.out.println("AndroidParserHarness: PASS");
  }
}
