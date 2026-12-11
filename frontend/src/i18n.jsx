import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';

// English strings are the keys; anything missing from this table simply stays in English.
export const AR = {
  // navigation / shell
  'Dashboard': 'لوحة التحكم', 'Exams': 'الامتحانات', 'My results': 'نتائجي', 'Courses': 'المقررات', 'Reports': 'التقارير', 'Users': 'المستخدمون', 'Notifications': 'الإشعارات',
  'Sign out': 'تسجيل الخروج', 'Skip to content': 'تخطي إلى المحتوى', 'Signed in as {role}': 'مسجّل الدخول بصفة {role}', 'Toggle navigation': 'تبديل القائمة', 'Main': 'القائمة الرئيسية',
  'Your profile': 'ملفك الشخصي', 'Profile': 'الملف الشخصي', 'Loading…': 'جارٍ التحميل…',
  // auth
  'Sign in': 'تسجيل الدخول', 'Sign in to your account': 'سجّل الدخول إلى حسابك', 'Email': 'البريد الإلكتروني', 'Password': 'كلمة المرور', 'Signing in…': 'جارٍ تسجيل الدخول…',
  'New here?': 'جديد هنا؟', 'Create an account': 'إنشاء حساب', 'Create account': 'إنشاء حساب', 'Full name': 'الاسم الكامل', 'I am a…': 'أنا…', 'Student': 'طالب', 'Instructor': 'مدرّس',
  'Creating…': 'جارٍ الإنشاء…', 'Already registered?': 'لديك حساب بالفعل؟', 'At least 8 characters, letters and numbers': '٨ أحرف على الأقل، حروف وأرقام',
  'Change password': 'تغيير كلمة المرور', 'Current password': 'كلمة المرور الحالية', 'New password': 'كلمة المرور الجديدة', 'Update password': 'تحديث كلمة المرور', 'Change photo': 'تغيير الصورة',
  // common
  'Cancel': 'إلغاء', 'Confirm': 'تأكيد', 'Retry': 'إعادة المحاولة', '‹ Prev': '‹ السابق', 'Next ›': 'التالي ›', '‹ Previous': '‹ السابق', 'Page {page} of {pages} · {total} results': 'صفحة {page} من {pages} · {total} نتيجة',
  '{total} results': '{total} نتيجة', '1 results': 'نتيجة واحدة', 'Search': 'بحث', 'All': 'الكل', 'Status': 'الحالة', 'Back': 'رجوع', 'Save': 'حفظ', 'Delete': 'حذف', 'Edit': 'تعديل', 'Remove': 'إزالة',
  // statuses
  'published': 'منشور', 'draft': 'مسودة', 'closed': 'مغلق', 'graded': 'تم التصحيح', 'in progress': 'قيد الحل', 'submitted': 'تم التسليم', 'active': 'نشط', 'inactive': 'غير نشط',
  'queued': 'في الانتظار', 'running': 'قيد التنفيذ', 'done': 'مكتمل', 'failed': 'فشل', 'upcoming': 'قريبًا', 'Passed': 'ناجح', 'Failed': 'راسب', 'Awaiting grading': 'بانتظار التصحيح',
  // dashboard
  'Welcome, {name}': 'مرحبًا، {name}', '+ New exam': '+ امتحان جديد', 'Students': 'الطلاب', 'Graded attempts': 'محاولات مصححة', 'Average score': 'متوسط الدرجات', 'Pass rate': 'نسبة النجاح',
  'Score distribution': 'توزيع الدرجات', 'Average score by month (%)': 'متوسط الدرجات شهريًا (%)', 'Exam performance': 'أداء الامتحانات', 'Exams taken': 'امتحانات تم حلها', 'Best score': 'أفضل درجة',
  'Passed ': 'نجح', 'Waiting for you': 'بانتظارك', 'Your recent results (%)': 'نتائجك الأخيرة (%)', 'Exams to take': 'امتحانات متاحة', 'Start': 'ابدأ', 'Resume': 'استكمال',
  'You are all caught up 🎉': 'لا يوجد شيء متبقٍ 🎉', 'No data yet.': 'لا توجد بيانات بعد.',
  // exams list
  'Exam title…': 'عنوان الامتحان…', 'Course': 'المقرر', 'All courses': 'كل المقررات', 'Sort by': 'ترتيب حسب', 'Newest': 'الأحدث', 'Title': 'العنوان', 'Exam date': 'تاريخ الامتحان',
  'Date': 'التاريخ', 'Duration': 'المدة', 'Marks': 'الدرجة', 'Results': 'النتائج', 'Publish': 'نشر', 'Close': 'إغلاق', 'View result': 'عرض النتيجة', 'No exams match your filters.': 'لا توجد امتحانات مطابقة.',
  'Draft': 'مسودة', 'Published': 'منشور', 'Closed': 'مغلق', 'Delete exam?': 'حذف الامتحان؟',
  // taking an exam
  'Submit': 'تسليم', 'Finish': 'إنهاء', 'Your answer': 'إجابتك', 'Time remaining': 'الوقت المتبقي', 'Submit exam?': 'تسليم الامتحان؟', 'Submit now': 'سلّم الآن',
  'Question {n} of {total} · {marks} mark(s)': 'السؤال {n} من {total} · {marks} درجة', 'Preparing your exam…': 'جارٍ تجهيز الامتحان…', 'Back to exams': 'العودة إلى الامتحانات',
  'You cannot change your answers after submitting.': 'لا يمكنك تعديل إجاباتك بعد التسليم.', 'Saving…': 'جارٍ الحفظ…', 'All changes saved': 'تم حفظ كل التغييرات', 'Unsaved changes': 'تغييرات غير محفوظة',
  'Choose one answer': 'اختر إجابة واحدة', 'True': 'صح', 'False': 'خطأ', 'Questions': 'الأسئلة',
  // results
  'Exam': 'الامتحان', 'Submitted': 'وقت التسليم', 'Score': 'الدرجة', 'Result': 'النتيجة', 'Review': 'مراجعة', 'You have not taken any exams yet.': 'لم تحل أي امتحان بعد.',
  'Percent': 'النسبة', 'Your answer: ': 'إجابتك: ', 'Correct answer: ': 'الإجابة الصحيحة: ', 'Awaiting manual grading': 'بانتظار التصحيح اليدوي', 'Instructor feedback:': 'ملاحظات المدرّس:',
  // courses
  'Enrol': 'سجّل', 'Enrolled': 'مسجّل', 'Pending': 'قيد الموافقة', 'Leave course': 'مغادرة المقرر', 'Request to join': 'طلب انضمام', 'Cancel request': 'إلغاء الطلب', 'Search courses': 'بحث في المقررات',
  'No courses found.': 'لا توجد مقررات.', 'New course': 'مقرر جديد', 'Create course': 'إنشاء مقرر',
  // users / notifications / reports
  'Search…': 'بحث…', 'Role': 'الدور', 'Admin': 'مدير', 'Add user': 'إضافة مستخدم', 'Deactivate': 'إيقاف', 'Activate': 'تفعيل', 'Reset password': 'إعادة تعيين كلمة المرور', 'Last login': 'آخر دخول',
  'Mark all as read ({unread})': 'تعليم الكل كمقروء ({unread})', 'You have no notifications.': 'لا توجد إشعارات.', 'Generate CSV': 'إنشاء CSV', 'Download CSV': 'تحميل CSV', 'Run worker now': 'تشغيل المعالج الآن',
};

const interpolate = (s, vars) => (vars ? Object.entries(vars).reduce((out, [k, v]) => out.split(`{${k}}`).join(String(v)), s) : s);
const Ctx = createContext({ t: interpolate, lang: 'en', setLang: () => {} }); // works without a provider (tests, English)
export const useI18n = () => useContext(Ctx);

export function I18nProvider({ children }) {
  const [lang, setLang] = useState(() => { try { return localStorage.getItem('lang') || 'en'; } catch { return 'en'; } });
  useEffect(() => {
    document.documentElement.lang = lang; document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
    try { localStorage.setItem('lang', lang); } catch { /* storage unavailable */ }
  }, [lang]);
  const t = useCallback((s, vars) => {
    let out = lang === 'ar' ? (AR[s] ?? s) : s;
    if (vars) Object.entries(vars).forEach(([k, v]) => { out = out.split(`{${k}}`).join(String(v)); });
    return out;
  }, [lang]);
  const value = useMemo(() => ({ t, lang, setLang }), [t, lang]);
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}
export function LangToggle({ className = 'btn small' }) {
  const { lang, setLang } = useI18n();
  return <button type="button" className={className} lang={lang === 'ar' ? 'en' : 'ar'} onClick={() => setLang(lang === 'ar' ? 'en' : 'ar')} aria-label={lang === 'ar' ? 'Switch to English' : 'التبديل إلى العربية'}>{lang === 'ar' ? 'English' : 'العربية'}</button>;
}
