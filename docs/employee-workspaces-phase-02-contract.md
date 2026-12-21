# STOCKMIND — Employee Workspaces — Phase 02

عقد التكامل للواجهات التشغيلية المشتركة. نقطة الانطلاق `2e49d6d` من `v1.2.0`، والفرع `feat/employee-workspaces` داخل `C:\xampp\htdocs\STOCKMIND-employee-workspaces`.

## Workspace access API

`GET /api/company/workspace-access` يعيد حالة المستخدم الحالي فقط. يتطلب `auth:sanctum` و`user.active` ودورًا تابعًا للشركة و`tenant.session` و`tenant`. لا يقبل معاملات بحث أو جسم الطلب أو معرّف شركة من العميل. يعيد `Cache-Control: private, no-store`.

مثال لمدير مستودع لديه مستودع واحد، مع توضيح أجزاء الاستجابة (مصفوفة `permissions` الفعلية تحتوي كل المفاتيح المستحقة):

```json
{
  "data": {
    "user_id": "12",
    "company_id": "7",
    "role": "warehouse_manager",
    "company_status": "active",
    "subscription_state": "active",
    "operations_allowed": true,
    "reason_code": null,
    "must_change_password": false,
    "subscription": null,
    "permissions": ["company.dashboard.view", "company.inventory.view", "company.warehouses.view"],
    "entitlements": {
      "has_forecasting": true,
      "has_ai_chatbot": false
    },
    "warehouses": [{ "id": "31", "name": "Central warehouse", "code": "CENTRAL" }]
  }
}
```

| الحقل | العقد |
| --- | --- |
| `user_id`, `company_id` | معرّفات عشرية نصية. يجب أن تطابق جلسة المستخدم الحالي في React. |
| `role` | أحد أدوار الشركة الأربعة، محسوب من الحساب الحالي. |
| `permissions` | قائمة مرتبة من `PermissionService::permissionsFor`، بعد تطبيق المنح والسحب. تعبّر عن RBAC حتى عند توقف التشغيل. |
| `company_status` | حالة الشركة الحالية. |
| `subscription_state` | `active`, `none`, `pending`, `cancelled`, `expired`, `scheduled`, `invalid`, `overlapping`. |
| `operations_allowed` | نتيجة حالة الحساب وكلمة المرور والشركة والاشتراك. تحتاج كل عملية كذلك إلى صلاحياتها ونطاقها. |
| `reason_code` | `null` أو `password_change_required` أو `company_inactive` أو `subscription_inactive`. |
| `entitlements` | قيمتان Boolean من `plan_snapshot` للاشتراك الفعال. تكونان `false` عند توقف التشغيل. لا تستبدلان الصلاحيات. |
| `warehouses` | المستودعات النشطة المصرح بقراءتها، مرتبة بالمعرّف، مع `id`, `name`, `code` فقط. `[]` تعني عدم وجود مستودعات متاحة، و`null` تعني أن قراءة النطاق غير متاحة حاليًا. |
| `subscription` | `null` للموظفين، أو ملخص `starts_at`, `expires_at` الإداري الموجود سابقًا لـ Company Admin المؤهل. |

يظل الاستعلام متاحًا خلال كلمة المرور المؤقتة لإظهار حالة الوصول. لا يعيد حينها بيانات المستودعات أو استحقاقات التشغيل. يُرفض طلب Super Admin بـ `403`، والجلسة غير الصالحة بـ `401` أو `403` حسب الحالة. صلاحيات التنفيذ تُفحص مجددًا داخل APIs الموجودة ومعاملات الكتابة.

## Frontend integration

- `useAuth()` من `context/contexts.js` يعيد `user`, `access`, `phase`, `refreshAccess`, `refreshUser`, `logout` بالإضافة إلى عقد `companyStatus` القديم. `companyStatus.data` يستخدم الاستجابة المشتركة، و`companyStatus.refresh` يشترك في طلب التحديث نفسه.
- `context/workspaceAccess.mjs` هو مرجع مشترك لعرض الوظائف. جميع مفاتيح الصلاحيات المستخدمة فيه مسجلة أصلًا في Laravel.

```jsx
const { access } = useAuth()
const mayReceive = canOperate(access, 'company.shipments.view', 'company.shipments.receive')
const mayUseForecast = canOperate(access, 'company.inventory.view', 'company.forecasting.view')
const maySelectWarehouse = canAccessWarehouse(access, warehouseId)
```

| الدالة | الاستخدام |
| --- | --- |
| `hasPermissions(access, ...keys)` | يتحقق من كل الصلاحيات الفعلية المطلوبة. |
| `hasEntitlement(access, feature)` | يتحقق من تشغيل الشركة والقيمة Boolean `true` لاستحقاق الميزة. |
| `canOperate(access, ...keys)` | يجمع التشغيل وكلمة المرور والصلاحيات واستحقاقات الميزات المرتبطة بالمفاتيح. |
| `canAccessWarehouse(access, id)` | يتحقق من قراءة المستودعات والتشغيل ووجود المعرّف في النطاق. |
| `canVisitCompanyArea(access, area)` | قاعدة عرض وحماية صفحة مشتركة وفق الدور والصلاحيات وإتاحة الصفحة للموظفين. |
| `companyDestination(access)` | وجهة الدخول المسموحة، مع أولوية Dashboard ثم الصفحات المصرح بإتاحتها ثم Notifications ثم `/company/access`. الحساب المقيد ينتقل إلى حالة الحساب أو تغيير كلمة المرور. |

`CompanyRoute` يحمي مساحة الشركة بالكامل، و`CompanyOperationalRoute` يتطلب الاشتراك والتشغيل. `CompanyAreaRoute` يحمي الصفحة ضمن قائمة الوظائف. `CompanyPermissionRoute` يُستخدم داخل المسار لإضافة شروط عملية محددة، ويمكن تقييده بـ `administrator` عند وجود شرط دور صريح في Laravel.

```jsx
<CompanyAreaRoute area="shipments">
  <CompanyPermissionRoute permissions={['company.shipments.view', 'company.shipments.receive']}>
    <ShipmentReceivingPage />
  </CompanyPermissionRoute>
</CompanyAreaRoute>
```

المثال يوضح العقد المستقبلي، وإتاحة منطقة `shipments` تتطلب موافقة واختبارات مرحلتها. تكفي في Phase 02 صفحات Dashboard وNotifications وAccess fallback وحالة الحساب وتغيير كلمة المرور للموظفين الثلاثة. تبقى مناطق العمليات الحالية إدارية حتى استكمال مراجعة المسارات الفرعية وأزرارها ومحددات سجلاتها. تبقى إدارة الموظفين والصلاحيات والفوترة وإعدادات الشركة والملف الإداري حصرية لـ Company Admin.

عند فقدان الصلاحية أو المستودع، تتغير هوية مساحة العمل في `CompanyLayout` وتُزال المكونات والطلبات والبيانات القديمة. يحدث التحقق عند الدخول واستعادة الجلسة، وعند العودة للتبويب أو التنقل مع دمج الطلبات القريبة، دوريًا كل 30 ثانية في التبويب المرئي، وعند ردود `403/404` التشغيلية. القيود المحددة من الخادم توقف عرض العمليات فورًا. فشل التحقق يؤدي إلى حالة مغلقة مع إعادة محاولة صريحة. لا يُعاد إرسال طلبات الكتابة آليًا. تحديث `companyStatus.refresh` يدمج طلب الوصول مع الحفاظ على دورة حياة تأكيد الدفع.

محددات السجلات في المراحل التالية تستخدم APIs المصرح بها والنطاق الحالي. عند `warehouses === null` يجب تجنب افتراض أن المستخدم لا يملك أي تعيينات. تُعاد مراجعة الوجهة والمصدر والعلاقات داخل Laravel عند الحفظ. صلاحيات قراءة وكتابة العملية قد تختلف نتيجة Revoke، لذلك يجب التأكد من صلاحيات loaders المطلوبة للنموذج قبل إتاحة وظيفته.

## Notifications

أسماء ومسارات الإشعارات الأربعة الحالية محفوظة، وتشمل القائمة والعدد غير المقروء وتعيين مقروء وتعيين الكل مقروء. تتطلب `company.notifications.view` وملكية المستلم والشركة. تبقى إمكانية إدارة إشعارات Company Admin خلال توقف الاشتراك وفق العقد السابق. يتطلب وصول الموظفين شركة واشتراكًا نشطين. تمر كتابات الموظفين عبر `OperationalWrite` مع إعادة فحص الصلاحية والجلسة. بيانات الحمولات الإدارية ملغاة في إشعارات الموظفين، ويظل `inventory_intelligence` نوعًا خاصًا بالمستلمين الإداريين وفق مولّد التنبيهات الحالي. لم يُضف أي نوع إشعار أو توليد جديد.

## Shared files — single integration owner

الملفات التالية مشتركة في المراحل القادمة. يتولى مسؤول دمج واحد تعديلها بالتتابع بعد مراجعة كل صفحة.

- `frontend/src/context/AuthProvider.jsx`, `contexts.js`, `workspaceAccess.mjs`
- `frontend/src/pages/auth/CompanyAccess.jsx`, `AuthPages.jsx`, `frontend/src/services/api.js`, `company.js`
- `frontend/src/layouts/CompanyLayout.jsx`, `WorkspaceLayout.jsx`
- `frontend/src/pages/company/CompanyWorkspace.jsx`, `EmployeeDashboard.jsx`
- `frontend/src/pages/company/operations/MetadataRecords.jsx`, `OperationsUI.jsx`, `RecordPicker.jsx`, `PartPages.jsx`, `CategoryPage.jsx`
- `frontend/src/pages/company/procurement/ProcurementWorkspace.jsx`, `frontend/src/services/procurement.js`
- `frontend/src/pages/company/intelligence/IntelligenceWorkspace.jsx`, `ReplenishmentSettings.jsx`
- `frontend/src/locales/company.js` وأي ملفات ترجمة مشتركة بين صفحات المشتريات والمخزون
- `backend/routes/stockmind-company-api.php`, `stockmind-purchasing-api.php`
- `backend/app/Services/Company/WorkspaceAccessService.php`, `AccountStatusService.php`, `NotificationInboxService.php`
- `backend/tests/Feature/Company/CompanyApiTest.php`, `frontend/tests/workspaceAccess.test.mjs`

## Proposed independent scopes (after owner approval)

| المسار | الملفات التي يمكن إسنادها باستقلالية | التنسيق المطلوب |
| --- | --- | --- |
| Warehouse Manager | `operations/WarehousePages.jsx`, `inventory/InventoryWorkspace.jsx`, `StockForm.jsx`, `stockOptions.js`, `pendingStock.js`, `assistant/AssistantWorkspace.jsx`, `intelligence/IntelligenceAnalytics.jsx` | قطع وتصنيفات وMetadataRecords ومحددات السجلات ينسقها مسؤول الدمج. تأكيد الشحنة ينسق مع مسؤول الشحنات. |
| Warehouse Employee / receiving | `procurement/Shipments.jsx`, `ShipmentWorksheets.jsx`; `backend/app/Http/Controllers/Api/Company/ShipmentController.php`, `backend/app/Http/Requests/Company/ProcurementQuery.php`, `backend/app/Services/Company/Procurement/ShipmentReadService.php`، وResource ورقة الاستلام المقترح و`backend/tests/Feature/Company/ShipmentApiTest.php` | يمتلك مسؤول واحد جميع تغييرات الشحنات للمدير والموظف، مع دمج `services/procurement.js`, `ProcurementWorkspace.jsx`, `stockmind-purchasing-api.php` بالتتابع. تُستكمل حماية عمليات المخزون المشتركة مع مسؤول المدير. |
| Purchasing Officer | `operations/SupplierPages.jsx`, `SupplierTerms.jsx`, `procurement/PurchasingOrders.jsx`, `intelligence/IntelligenceRecommendations.jsx`, `backend/tests/Feature/Company/PurchaseOrderApiTest.php` | تنسيق `PartPages`, `MetadataRecords`, `ProcurementWorkspace`, `services/procurement` و`IntelligenceWorkspace` مع مسؤول الدمج. |

تُفتح إدخالات التنقل والمسارات المشتركة عند التحقق من كل وظيفة فقط. تبقى صلاحيات Laravel والسقوف والروابط بين الشركات وقواعد revision وidempotency مرجعية التنفيذ. لا يحتاج هذا العقد إلى تعديل جداول أو إضافة مفاتيح صلاحيات.

## Verification evidence

| التحقق | النتيجة |
| --- | --- |
| PHPUnit 11.5.58, SQLite `:memory:` | 168 tests, 3,393 assertions, PASS |
| Laravel PHPUnit, MariaDB 10.4.32، instance معزولة على loopback port 13327 | 164 passed, 4 pre-existing SQLite-only image tests skipped, 3,150 assertions |
| Frontend Node tests | 12 passed (5 shared access tests added) |
| ESLint and Vite production build | PASS |
| Chrome عبر Playwright، بيئة HTTP منفصلة وقاعدة SQLite ملف مؤقت | 39 browser checks + 8 focused regression checks, zero uncaught page errors |
| Route registry | 157 application routes, 162 total (one intentional `GET /api/company/workspace-access`) |
| Permission registry | 46, with 15 Platform and 31 Company permissions |

اختبارات المتصفح استخدمت حسابات اصطناعية لجميع الأدوار، مستودعات 0 و1 و2، رصيدًا معزولًا، منحًا وسحبًا وتعيينًا أثناء الجلسة، مسارات مباشرة مرفوضة قبل طلب API، كلمة مرور مؤقتة، توقف شركة واشتراك، إلغاء جلسة، ملكية الإشعارات، رفض 403 وإعادة تحقق دون إعادة كتابة، فشل قراءة الوصول واستعادتها، وتحقق 419 مع إعادة تقديم صريحة. اختُبرت العربية والإنجليزية والثيمات للحسابات الخمسة، ومسارات الإدارة الأساسية، وحالة دفع Stripe اصطناعية مسجلة مسبقًا دون إجراء معاملة خارجية.

تم استخدام PHPUnit على SQLite `:memory:` وعلى schema MariaDB جديدة تم التحقق من عنوانها ومنفذها ومجلد بياناتها بواسطة `stockmind-company-test-support.php verify` قبل migrations. اختبار HTTP استخدم ملف SQLite مخصصًا يحتوي بيانات اصطناعية فقط. لم تُستخدم قاعدة التطوير أو حزمة المناقشة أو أرشيف الدراسة.

لم يبدأ تنفيذ ورقة الاستلام المحدودة أو صفحات الموظفين التشغيلية المتبقية. المرحلة التالية تنتظر موافقة المالك.
