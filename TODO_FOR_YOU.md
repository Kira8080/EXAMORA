# اللي لازم تعمله إنت (مفيش حد يقدر يعمله غيرك)

## 1) Supabase (10 دقايق)
- [ ] اعمل مشروع على supabase.com واحفظ الـ database password.
- [ ] Connect → **Session pooler** → انسخ الـ URI (حط الباسورد مكان `[YOUR-PASSWORD]`).
- [ ] على جهازك: `export DATABASE_URL="..."` ثم `php bin/migrate.php` ثم `php database/seed.php`.
- [ ] (اختياري للـ uploads) Storage → New bucket اسمه `examora-uploads` **Private**، وحط `SUPABASE_URL` و`SUPABASE_SERVICE_KEY` (service_role) في Render. ما تحطهمش في الكود أو GitHub أبدًا.
- [ ] جرّب upload صورة بروفايل بعد الربط وتأكد إن الملف ظهر في الـ bucket (الجزء ده ماتجرّبش على Supabase حقيقي).

## 2) GitHub
- [ ] اعمل repo وارفع المشروع، وضيف الدكتور collaborator.
- [ ] اشتغلوا على **feature branches + Pull Requests** (الـ rubric بيقيس توازن المساهمات): كل عضو يعمل commits حقيقية باسمه، حتى لو قسمتوا الشغل بعد كده.
- [ ] تأكد إن `.env` مش مرفوع.

## 3) النشر على Render
- [ ] Render → New → Blueprint → اختار الـ repo.
- [ ] Environment: `DATABASE_URL` (+ متغيرات Supabase Storage لو هتستخدمها).
- [ ] انسخ **Deploy Hook** من إعدادات الخدمة → GitHub Secrets: `RENDER_DEPLOY_HOOK` و`LIVE_URL` (رابط الموقع بدون `/` في الآخر).
- [ ] اعمل push على `main` وراقب GitHub Actions لحد ما يبقى أخضر.
- [ ] افتح الرابط من موبايل وكمبيوتر، وسجّل دخول بالثلاث حسابات، وجرّب: إنشاء امتحان ← نشره ← حله كطالب ← تقرير CSV.
- [ ] الخطة المجانية بتنام بعد خمول: افتح الموقع قبل العرض بدقيقتين عشان تتفادى الـ cold start.
- [ ] اكتب الرابط الحقيقي في `README.md` (مكان TODO).

## 4) اللي لازم تتأكد منه بعينك
- [ ] **المظهر على الموبايل/التابلت** (375 / 768 / 1440): أنا ماقدرتش أفتح متصفح هنا. شغّل Lighthouse (Accessibility) واصلح أي ملاحظة، وافتح DevTools وتأكد من **zero console errors**.
- [ ] شغّل مجموعة الـ E2E: `cd e2e && npm ci && npx playwright install chromium` ثم `BASE_URL=http://localhost:8000 npx playwright test` (بتفحص accessibility والـ responsive وـ console errors، ماتجرّبتش عندي لأن مفيش متصفح). لو الـ CI job اسمه e2e فشل في GitHub ماتقلقش: شيل `continue-on-error` بعد ما تظبطه.
- [ ] جرّب الـ real-time: افتح حساب طالب وحساب دكتور في نافذتين، انشر امتحانًا وشوف الإشعار بيوصل فورًا.
- [ ] خد screenshots للتقرير.

## 5) ورق التسليم
- [ ] كمّل `docs/TECHNICAL_REPORT.md` (الأسماء، التاريخ، جدول مساهمة كل عضو، screenshots) وصدّره PDF.
- [ ] ارسم الـ wireframes بشكل أنضف في Figma لو حابب (الموجود ASCII كبداية).
- [ ] سلّم: رابط الـ repo + رابط الموقع + الحسابات التلاتة + PDF.
- [ ] تأكد إنك سلّمت الـ milestones في مواعيدها (كل تأخير = خصم 10%).

## 6) الدفاع الشفهي (15 درجة)
- [ ] اقرأ `docs/DEFENSE_NOTES.md` وافتح الملفات المذكورة فيه واتأكد إنك فاهم كل سطر. الـ rubric بيسمح بالـ AI بشرط إن كل عضو يشرح ويعدّل أي سطر.
- [ ] جرّب تعدّل حاجة صغيرة live (مثلًا نسبة النجاح الافتراضية أو رسالة خطأ) وتشغّل الاختبارات.

## ملاحظات
- الواجهة القديمة محفوظة في `legacy/index.html` للمرجعية فقط (مش بتتنشر).
- لو غيّرت الـ schema: ضيف ملف جديد في `supabase/migrations/` (مثلًا `003_xxx.sql`) واشغّل `php bin/migrate.php` — ما تعدّلش الملفات القديمة.
