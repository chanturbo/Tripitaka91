/* -- LIST OF Constants used in APIs -- */

// Example
const String tSecretAPIKey = "tripiaka91_b2da6ds3df3e785v8ddc59198f7615ba";
const int tSpeakNum = 10;
const int tCorrectNum = 1;

///////////// WEB-CONFIG ///////////////////
// โดเมนกำหนดได้ตอน build โดยไม่ต้องแก้โค้ด ถ้าไม่ส่งค่าใด ๆ จะใช้โดเมนปัจจุบัน
// และได้ผลเหมือนเดิมทุกอย่าง
//
//   เปลี่ยนโดเมนทั้งชุด (www., youtube.):
//     flutter build apk --dart-define=TRI91_DOMAIN=example.com
//   ทดสอบกับเซิร์ฟเวอร์ในเครื่อง (เฉพาะเว็บและ API, ต้องลงท้ายด้วย "/"):
//     flutter run --dart-define=TRI91_SITE_URL=http://localhost:8096/
//   API อยู่คนละที่กับ <เว็บ>/workspace/ (ต้องลงท้ายด้วย "/"):
//     flutter build apk --dart-define=TRI91_API_URL=https://api.example.com/
//
// หรือเก็บค่าไว้ในไฟล์ JSON แล้วใช้ --dart-define-from-file=config/prod.json

/// ชื่อโดเมนหลัก ใช้สร้างเว็บหลัก (www.) และ subdomain อื่น ๆ
const String tDomain = String.fromEnvironment(
  'TRI91_DOMAIN',
  defaultValue: 'tripitaka91.com',
);

/// เว็บไซต์หลัก (หน้าเว็บ, console.php, member.php, sso_login.php)
const String tURLmain = String.fromEnvironment(
  'TRI91_SITE_URL',
  defaultValue: 'https://www.$tDomain/',
);

/// โฟลเดอร์ของ PHP API ที่แอปเรียก (ทุก tURL... ด้านล่างต่อจากค่านี้)
const String tURL = String.fromEnvironment(
  'TRI91_API_URL',
  defaultValue: '${tURLmain}workspace/',
);

/// ตัวเปิดไฟล์ PDF หนังสือบนเว็บ ใช้ต่อด้วย `?filename=ebook-<n>.pdf`
const String tURLpdf = "${tURLmain}pdf/showpdf.php";

/// เว็บรวมวิดีโอ เป็น subdomain ของโดเมนหลัก
const String tURLyoutube = "https://youtube.$tDomain";

/// เปิดเมนูสรุปหัวข้อธรรมจาก YouTube เมื่อได้รับอนุมัติแล้ว
const bool tShowYoutubeSummary = bool.fromEnvironment(
  'TRI91_SHOW_YOUTUBE_SUMMARY',
  defaultValue: false,
);

/// แสดงลิงก์เว็บไซต์ Dhamma Youtube Timestamp
const bool tShowYoutubeTimestamp = bool.fromEnvironment(
  'TRI91_SHOW_YOUTUBE_TIMESTAMP',
  defaultValue: false,
);

const String tURLrandom = "${tURL}random.php";
const String tURLtitle = "${tURL}showtitle.php";
const String tURLtitleShow = "${tURL}showtitleshow.php";
const String tURLtitleSearch = "${tURL}showtitlesearch.php";
const String tURLtitleSearchRandom = "${tURL}showtitlesearchrandom.php";
const String tURLtitleShowInPage = "${tURL}showtitleshowinpages.php";
const String tURLtitleSearchTotal = "${tURL}totalsearchtitle.php";
const String tURLtitleDict = "${tURL}showdictsearch.php";
const String tURLtitleDictAll = "${tURL}showdictall.php";
const String tURLtitleDictInPage = "${tURL}showdictsearchinpage.php";
const String tURLtitleUserInPage = "${tURL}showuserinpage.php";
const String tURLtitleUserInPageSpeak = "${tURL}showuserinpagespeak.php";
const String tURLtitleUserInPageCorrect = "${tURL}showuserinpagecorrect.php";
const String tURLtitleUserInPageCorrectSpeak =
    "${tURL}showuserinpagecorrectspeak.php";
const String tURLtitleDictbt = "${tURL}showdictbtsearch.php";
const String tURLtitleDictbtAll = "${tURL}showdictbtall.php";
const String tURLbooktri91Search = "${tURL}totalsearchtri.php";
const String tURLbooktri91SearchSplit = "${tURL}totalsearchtri_split.php";
const String tURLdictSearch = "${tURL}totalsearchdict.php";
const String tURLdictbtSearch = "${tURL}totalsearchdictbt.php";
const String tURLbooktri91 = "${tURL}showbook.php";
const String tURLbooktri91Html = "${tURL}showbook_html.php";
const String tURLbooktri91Line = "${tURL}showbookline.php";
const String tURLbooktri91All = "${tURL}showbookall.php";
const String tURLuserChk = "${tURL}user_chk.php";
const String tURLuserChangePass = "${tURL}user_change_pass.php";
const String tURLuserUpdateProfile = "${tURL}user_update_profile.php";
const String tURLshowUser = "${tURL}user_show.php";
const String tURLgetLogUser = "${tURL}get_user_activity_log.php";
const String tURLshowUserSum = "${tURL}user_sum.php";
const String tURLshowlogedit = "${tURL}show_logedit.php";
const String tURLshowlogEditWithUser = "${tURL}show_logedit_withuser.php";
const String tURLshowlogEditWithAll = "${tURL}show_logedit_withall.php";
const String tURLshowlogEditWithPage = "${tURL}show_logedit_withpage.php";
const String tURLshowlogSpeechWithUser = "${tURL}show_logspeech_withuser.php";
const String tURLshowlogSpeechWithAll = "${tURL}show_speakedit_withall.php";
const String tURLshowlogEditSum = "${tURL}show_logedit_sum.php";
const String tURLshowlogSpeechSum = "${tURL}show_logSpeech_sum.php";
const String tURLlogOut = "${tURL}log_out.php";
const String tURLchkUserPass = "${tURL}user_chk_user_pass.php";
const String tURLchkSaveUser = "${tURL}user_save.php";
const String tURLconfirmVoiceChoice = "${tURL}user_confirm_voice_choice.php";
const String tURLWaitconfirmUser = "${tURL}user_waitcount_regis.php";
const String tURLgetIP = "${tURL}get_ip.php";
const String tURLlogEditSave = "${tURL}save_logedit.php";
const String tURLlogSpeechSave = "${tURL}save_logspeech.php";
const String tURLSoundsGetLink = "${tURL}speech.php";
const String tURLSoundsGetLinkM = "${tURL}speech_m.php";
const String tURLLogReads = "${tURL}log_reads.php";
const String tURLLogSearch = "${tURL}log_history.php";
const String tURLShowSearchTri = "${tURL}show_search_tri91.php";
const String tURLupdateLogEdit = "${tURL}update_logedit.php";
const String tURLupdateLogEditConfirm = "${tURL}update_logedit_confirm.php";
const String tURLupdateSpeakConfirm = "${tURL}update_speak_confirm.php";
const String tURLdelSpeakConfirm = "${tURL}del_logspeech.php";
const String tURLeditSpeakConfirm = "${tURL}edit_logspeech.php";
const String tURLsuscessSpeakConfirm = "${tURL}confirm_speak.php";
const String tURLsuscessCorrectConfirm = "${tURL}confirm_correct.php";
const String tURLsaveLogEditDispute = "${tURL}save_logedit_dispute.php";
const String tURLshowLogEditDisputeWithAll =
    "${tURL}show_logedit_dispute_withall.php";
const String tURLresolveLogEditDispute = "${tURL}resolve_logedit_dispute.php";
const String tURLwords = "${tURL}show_words.php";
const String tURLdeleteUser = "${tURL}delete_user.php";
const String tURLgoogleLogin = "${tURL}google_login.php";
const String tURLsyncBookLines = "${tURL}sync_book_lines.php";
const String tURLwebSsoToken = "${tURL}web_sso_token.php";
// งานในหน้าสมาชิกที่ใช้ตรรกะเดียวกับ member.php (ข้อโต้แย้งของฉัน, ช่วยตรวจสอบ,
// ส่งกลับแก้ไข) ต้องส่งหลักฐานยืนยันตัวตน ดู lib/widget/login/member_api.dart
const String tURLappMemberApi = "${tURL}app_member_api.php";

// Web application OAuth client ID จาก Google Cloud Console (โปรเจกต์ Tripitaka91)
// ใช้เป็น serverClientId ตอนเรียก GoogleSignIn.instance.initialize() เพื่อให้
// ID token มี aud ตรงกับค่านี้ ซึ่งฝั่ง backend (google_login.php) ต้องเช็คให้ตรงกันด้วย
const String tGoogleWebClientId =
    "678536711643-1p9avbk9b8t9tu3r8i4f8crkn8ap566k.apps.googleusercontent.com";
