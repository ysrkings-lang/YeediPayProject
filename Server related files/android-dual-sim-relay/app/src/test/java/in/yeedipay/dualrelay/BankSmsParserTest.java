package in.yeedipay.dualrelay;
import org.junit.Test;
import static org.junit.Assert.*;
public class BankSmsParserTest {
 @Test public void parsesIciciCreditAndRejectsOtp(){
   BankTransaction t=BankSmsParser.parse("AD-ICICIB","INR 1,000.00 credited to Account XX270. UPI Ref No 123456789012",System.currentTimeMillis());
   assertNotNull(t); assertEquals("ICICI",t.bank); assertEquals("270",t.accountLast4); assertEquals("123456789012",t.reference);
   assertNull(BankSmsParser.parse("AD-ICICIB","OTP 123456 for your transaction",System.currentTimeMillis()));
 }
 @Test public void resolvesThreeDigitMaskOnlyAgainstConfiguredFour(){assertEquals("1270",AccountMaskResolver.resolve("1270","270"));assertNull(AccountMaskResolver.resolve("1270,2270","270"));}
}
