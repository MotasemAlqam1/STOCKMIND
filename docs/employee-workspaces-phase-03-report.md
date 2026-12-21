# STOCKMIND — Employee Workspaces — Phase 03

**النتيجة — PASS ضمن نطاق المرحلة الثالثة.**

## الملخص

تستخدم واجهة Warehouse Manager صفحات STOCKMIND التشغيلية الموجودة وتطبق الصلاحيات الفعلية والاستحقاقات ونطاق المستودعات من `workspace-access`. تشمل مساحة العمل المستودعات وطوابقها وأرففها، كتالوج القراءة، المخزون، أوامر الشراء للقراءة، استلام الشحنات، وتحليلات المخزون والمساعد عند استحقاقهما. تستمر إعادة التحقق في Laravel على كل طلب. اقتصرت تغييرات التطبيق في المرحلة على React.

## مصفوفة المسارات والإجراءات

تبدأ المفاتيح أدناه بـ `company.`. تتطلب المسارات التشغيلية أيضًا جلسة وحسابًا مؤهلين وكلمة مرور دائمة وشركة واشتراكًا نشطين.

| صفحة React | صلاحيات العرض والمتطلبات | الإجراءات وحدودها |
| --- | --- | --- |
| `/company/warehouses` والتفاصيل والطوابق | `warehouses.view` والمستودع النشط المعيّن | `warehouses.manage` لتعديل معلومات المستودع وإضافة وتعديل وتفعيل وتعطيل الطوابق والأرفف. يشمل عرض العناصر الفرعية غير النشطة حين تسمح الخدمة. إنشاء المستودع ودورة حالته وبيانات السعة تبقى إدارية. |
| `/company/parts` والتفاصيل والصور الخاصة | `parts.view` | البحث والفرز والترقيم والصور عبر الطلبات الحالية. محدد التصنيف وأسماؤه يحتاجان `categories.view` مستقلًا. يحافظ الجدول على عرض اسم التصنيف المضمّن في الاستجابة دون طلب لكل صف. |
| `/company/categories` | `categories.view` | عرض القائمة والتفاصيل. تعديل الكتالوج وحالته وصوره محكوم بالصلاحيات الإدارية القائمة. |
| `/company/inventory` والأرصدة والملخص والحركات | `inventory.view` | قراءة من النطاق الفعلي. تستخدم مصفاة المستودع التعيينات المتاحة، وتستخدم النماذج محددات المواقع الحالية. |
| `/company/inventory/stock/:operation` | صلاحية القراءة السابقة، `warehouses.view` و`parts.view` لتشغيل المحددات والمعاينة وسجل الاسترداد | الافتتاح والتسوية بـ `inventory.adjust`، الاستلام بـ `inventory.receive`، الصرف بـ `inventory.issue`، التحويل بـ `inventory.transfer` ضمن النطاق عند الطرفين. تظل مفاتيح Idempotency والمعاملات القائمة مرجعية الحفظ. يحجب النموذج تفاصيل المحاولة المحفوظة وإعادة إرسالها إذا خرج أحد مستودعاتها من النطاق. |
| `/company/purchase-orders` والتفاصيل | `purchase_orders.view` والمستودع المعيّن | يعرض الحالة والحقول التي تعيدها الخدمة، بما فيها الأسعار المصرح بها أصلًا. إجراءات الإنشاء والتعديل والاعتماد والرفض والإلغاء والتعليم كمرسل محجوبة عن مدير المستودع. |
| `/company/shipments` والتفاصيل | `shipments.view`، المستودع المرجعي وجميع وجهات التوزيع وفق نطاق Laravel | الوصول وتعديل الملاحظات وإلغاء المسودة بـ `shipments.receive`. الفحص يحتاج أيضًا `purchase_orders.view` لقراءة البيانات القائمة. التوزيع يحتاج كذلك `warehouses.view` للمحددات. التأكيد بـ `shipments.confirm` عند اكتمال التوزيع، عبر المسار الحالي الذي يرحّل الحركة مرة واحدة. |
| `/company/intelligence` | `inventory.view` و`warehouses.view` لاختيار النطاق. العرض العام وتاريخ الطلب بـ `reports.view`، واختيار القطعة بـ `parts.view` | التنبؤ والإعدادات للقراءة بـ `forecasting.view` واستحقاق الخطة. التوصيات تتطلب كذلك الموردين وأوامر الشراء فتغيب عن المدير. لا يُستدعى API الاشتراك الإداري. |
| `/company/ai` | `ai.use` واستحقاقه | موضوعات المخزون والشراء والطلب والتنبؤ تمر بشروط المصدر والمحددات. موضوعات الطلب والتنبؤ والتوصيات تتطلب استحقاق التنبؤ. تمنع الصلاحيات الناقصة موضوع التوصيات. يطبق الخادم قواعد ملكية المحادثات والمراجع. |

المفاتيح الافتراضية الستة عشر هي `dashboard.view` و`warehouses.view/manage` و`categories.view` و`parts.view` و`inventory.view/receive/issue/transfer/adjust` و`purchase_orders.view` و`shipments.view/receive/confirm` و`reports.view` و`notifications.view`. السقف 18 بإضافة `forecasting.view` و`ai.use` القابلتين للمنح. يبقى سجل Laravel **46 صلاحية وخمسة أدوار**. قائمة المرحلة **157 مسار تطبيق و162 إجمالًا**.

## ملفات المرحلة 03

| المجلد | الملفات |
| --- | --- |
| `frontend/src/context` | `workspaceAccess.mjs` |
| `frontend/src/pages/auth` | `CompanyAccess.jsx` |
| `frontend/src/pages/company` | `CompanyWorkspace.jsx` |
| `frontend/src/pages/company/operations` | `WarehousePages.jsx`, `MetadataRecords.jsx`, `CategoryPage.jsx`, `PartPages.jsx` |
| `frontend/src/pages/company/inventory` | `InventoryWorkspace.jsx`, `StockForm.jsx`, `pendingStock.js` |
| `frontend/src/pages/company/procurement` | `ProcurementWorkspace.jsx`, `PurchasingOrders.jsx`, `Shipments.jsx`, `ShipmentWorksheets.jsx` |
| `frontend/src/pages/company/intelligence` | `IntelligenceWorkspace.jsx`, `ReplenishmentSettings.jsx` |
| `frontend/src/pages/company/assistant` | `AssistantWorkspace.jsx` |
| `frontend/tests` | `workspaceAccess.test.mjs` |
| التسليم | `EMPLOYEE-WORKSPACES-HANDOFF.md`، هذا التقرير، ولقطات QA الموضحة أدناه |

## التحقق الآلي

| الفحص | النتيجة مقارنة بالمرحلة 02 |
| --- | --- |
| PHPUnit مع SQLite `:memory:` | 168 ناجحة، 3,393 تحققًا، مطابقة |
| PHPUnit مع MariaDB 10.4.32 وقاعدة QA جديدة على `127.0.0.1:13337` | 164 ناجحة، 3,150 تحققًا، 4 اختبارات صور خاصة بـ SQLite متجاوزة كما في المرجع |
| Node | 15 ناجحة مقابل 12، لتغطية شروط الحراس والمحددات والاستحقاقات |
| ESLint وVite production build | ناجحان |
| Pint | لا تنطبق على هذه المرحلة لأن ملفات PHP لم تتغير فيها |

## تحقق Chrome وPlaywright

أُنجزت 18 مجموعة تحقق على Chrome مع HTTP حقيقي، وجلسات منفصلة، وقاعدة SQLite ومجلد تخزين مخصصين خارج مستودع الإصدار. شملت الجولة الأساسية 10 مجموعات، ثم اكتملت المجموعات الثماني الباقية في جولات مركّزة. توقفت الجولة الأساسية عند مهلة انتظار حدث التركيز في مشغّل الاختبار بعد نجاح السيناريوهات العشرة. أكملت الجولات المركّزة التحقق من تحديث الصلاحيات باستخدام حدث إعادة التحقق نفسه في التطبيق، ومن تحديثات النطاق والاشتراك والجلسة مع استجابات Laravel الفعلية.

- تحققت لوحتا Company Admin وSuper Admin، وتقييد صفحات Warehouse Employee وPurchasing Officer، ومنع الروابط الإدارية المباشرة ورفض طلبات كتابة المستودع وأوامر الشراء من المدير.
- تحققت حالات صفر ومستودع واحد ومستودعين، وإزالة التعيين وإعادته خلال الجلسة. أعاد Laravel `403` للمستودع غير المعيّن داخل الشركة و`404` لسجل الشركة الأخرى. رُفض التحويل خارج النطاق وأُنجز التحويل بين مستودعين معيّنين من الواجهة.
- جرى تعديل عنوان المستودع من الواجهة، وإنشاء طابق ورف وتغيير حالة الرف بواجهة API، وعرض الرف غير النشط في الواجهة. بقي الكتالوج للقراءة، وحُمّلت صورة PNG اصطناعية خاصة. استمرت صفحة القطعة بعد سحب `categories.view` دون طلب تفاصيل التصنيف.
- جرى اختبار رفض إعادة الافتتاح فوق رصيد موجود، وافتتاح رصيد جديد بسبع وحدات، واستلام وصرف وتسوية وتحويل، وإعادة الاستلام بالمفتاح نفسه دون إضافة رصيد مكرر. حُققت الأرصدة قبل وبعد العملية من Laravel.
- أكملت واجهة الشحن تسجيل الوصول والفحص والتوزيع والتأكيد، ورحّل التأكيد حركة واحدة من أربع وحدات. أُلغي Draft آخر من الواجهة. سحب صلاحيات الاستلام والقراءة حجب المسار المباشر لورقة الفحص.
- تحققت واجهة تاريخ الطلب والاستحقاقات الخاصة بالتنبؤ وإعدادات القراءة وموضوعات AI، مع غياب التوصيات وطلبات الاشتراك أو السعة أو الموردين غير المصرح بها. لم يُستدع مزود AI حي.
- تحققت حالة انتهاء اشتراك المدير في جلسة مفتوحة وإعادة ضبط كلمة مروره المؤقتة وإلغاء الجلسة، إضافة إلى اختبار كلمة مرور مؤقتة عند الدخول لحساب منفصل. تحققت شاشة سطح المكتب بالإنجليزية في الوضع الفاتح، والجهاز اللوحي والهاتف بالعربية في الوضع الداكن. اختُبر إغلاق حواري التفاصيل والتنقل بزر Escape وإعادة التركيز.

### لقطات من بيانات QA الاصطناعية

- [طابق المستودع وإدارة الأرفف](screenshots/employee-workspaces-phase-03/warehouse-floor.png)
- [مراجعة تحويل المخزون](screenshots/employee-workspaces-phase-03/inventory-transfer.png)
- [مراجعة تأكيد الشحنة](screenshots/employee-workspaces-phase-03/shipment-confirmation.png)
- [المستودعات على جهاز لوحي بالعربية والوضع الداكن](screenshots/employee-workspaces-phase-03/warehouses-tablet-rtl-dark.png)
- [التنقل بالهاتف بالعربية والوضع الداكن](screenshots/employee-workspaces-phase-03/navigation-mobile-rtl-dark.png)

## الاعتماديات والتسليم

يحتاج موظف المستودع في Phase 04 إلى قراءة مخصصة لورقة الفحص والتوزيع تحت صلاحيات الشحن الفعلية دون توسيع `purchase_orders.view`. يستخدم مدير المستودع القراءة المصرح بها حاليًا، ويعتمد الحد النهائي لكمية الاستلام على Laravel. تبقى مراحل Warehouse Employee وPurchasing Officer محجوبة. تتطلب تجربة AI مع مزود حي اشتراكًا ومزودًا مهيأين. تغطي اختبارات Laravel الحالية سلوك المزود من خلال بدائل الاختبار.

يتولى مسؤول دمج واحد تعديل `workspaceAccess.mjs` و`CompanyAccess.jsx` و`CompanyWorkspace.jsx` و`ProcurementWorkspace.jsx` و`Shipments.jsx` و`ShipmentWorksheets.jsx` و`services/procurement.js` وملفات حراس المخزون والكتالوج المشتركة بالتتابع. يُضاف أي API خاص بورقة الاستلام في سياق Phase 04.

الفرع `feat/employee-workspaces` والـ worktree `C:\xampp\htdocs\STOCKMIND-employee-workspaces`. ظل `main` و`origin/main` ووسم `v1.2.0` عند `2e49d6d74f9e6b6099862a54c07d47f1cd127b5a`. تطابقت بصمتا SHA-256 لسجلي أسماء وأحجام وتواريخ ملفات حزمة المناقشة قبل وبعد العمل `5774B084DA5D930C11B5F0C796C4B0CF73EC373A6DFC1103DDD85C017474C960`. لم يُستخدم مخزن بيانات الحزمة أو قاعدة التطوير. اجتاز `git diff --check` الفحص وتبقى التغييرات محلية بلا staging.

## بصمات ملفات Phase 02 عند الاستلام

قيم Git blob التالية جُمعت قبل التحرير في الـ worktree نفسها.

```text
3ad351c2f209a4b7f4610d889d661d5d0f6211d1 backend/app/Http/Resources/Platform/NotificationResource.php
333e8b527cc8e6d4e4999df321a8811ce2e387bd backend/app/Services/Company/AccountStatusService.php
55411b4e371cf7423c20f8fd7ff47765a0ef72da backend/app/Services/Company/NotificationInboxService.php
4840fe67c9d870a8f9bebb3092e911dcd04da7c4 backend/routes/stockmind-company-api.php
7ff5c8b379bafa7d7a95a7833b7a9aaab4d91fad backend/tests/Feature/Company/CompanyApiTest.php
9cd268331f03322c0e7c16d33e4dbc445794c9a6 frontend/src/context/AuthProvider.jsx
9bb0d9c97426abdd062476b8d02ec19696452db6 frontend/src/layouts/CompanyLayout.jsx
00d71c422ed36939936e9ea498fd6ec49038bbf0 frontend/src/layouts/WorkspaceLayout.jsx
67fa652b8deafc4a045580ae55e7f2b715add727 frontend/src/locales/company.js
fd58f9a25a833b8e1d30bb70258b24077ee5f492 frontend/src/pages/auth/AuthPages.jsx
dfdc7c3cc67fb5dfeec434ddb98f1c160db219bf frontend/src/pages/auth/CompanyAccess.jsx
17d527f11f078187198e12cd80233a3c6f1d7ceb frontend/src/pages/company/CompanyWorkspace.jsx
e484f29e604b00190aaf7fecd6451659a31438a3 frontend/src/services/api.js
56e0df01d636ea6786411e986fc01507fb240c76 frontend/src/services/company.js
f99328cadca19cc63d18f59609f9be90eb180dda EMPLOYEE-WORKSPACES-HANDOFF.md
87db0abc0cf283969c1be865a5ef3bcd342fc8d0 backend/app/Http/Controllers/Api/Company/WorkspaceAccessController.php
c67727e5b47c3390e5b362c294e5a279caf98bd2 backend/app/Services/Company/WorkspaceAccessService.php
542c5ec0dbfd207fb0cc9e8b847917ea603954a2 docs/employee-workspaces-phase-02-contract.md
e9bad82dc12b56b0807c73834c47153ca231b347 frontend/src/context/workspaceAccess.mjs
d5e8c78df4df59bda1a6fb5c06cc6d676c902d54 frontend/src/pages/company/EmployeeDashboard.jsx
7d7dd548e7f4beb60cc469af18f95d7909f2bf62 frontend/tests/workspaceAccess.test.mjs
```
