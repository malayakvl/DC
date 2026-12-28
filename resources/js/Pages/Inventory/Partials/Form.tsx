import React, { useMemo, useState, useRef, useEffect } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';
import { ChevronDown, ChevronRight, Pencil, Trash2, Plus, RefreshCw, CheckCircle2, X } from 'lucide-react';
import MaterialPicker, { type CatalogMaterial } from './MaterialPicker';
import SurplusRow, { type SurplusPayload } from './SurplusRow';
import FormHeader from '../../../Components/Common/FormHeader';
import StickyFormFooter from '../../../Components/Common/StickyFormFooter';
import ConfirmDialog, { useConfirmation } from './ConfirmDialog';

type Id = number | string;
type Decimal = number | string;
type MaterialInfo = {
  material_id: Id; material_name: string | null; articul?: string | null;
  fact_unit_name?: string | null; unit_name?: string | null;
  weight?: Decimal | null; expected_uses?: Decimal | null; is_instrument?: boolean;
};
type Queued = { material: CatalogMaterial; initial?: SurplusPayload };
const catalog = (m: MaterialInfo): CatalogMaterial => ({
  id: m.material_id, name: m.material_name ?? `#${m.material_id}`,
  articul: m.articul ?? null, producer_name: null, weight: m.weight ?? null,
  unit_name: m.unit_name ?? null, fact_unit_name: m.fact_unit_name ?? null,
  is_instrument: !!m.is_instrument, expected_uses: m.expected_uses ?? null,
});
export type InventoryProps = {
  storeData: { id: Id; name: string }[];
  permissions?: { post: boolean; view: boolean };
  formData: { id: Id; store_id: Id; document_number: string; document_date: string; inventory_type: 'full' | 'partial'; status: 'draft' | 'posted'; comment: string | null; empty_confirmed_at?: string | null; snapshot_at?: string | null };
  formRowData: (MaterialInfo & { id: Id; batch_id: Id | null; is_instrument: boolean; expiry_date: string | null; accounting_fact_qty: Decimal; actual_fact_qty: Decimal | null; actual_qty: Decimal | null; accounting_uses_left: Decimal | null; accounting_cost_left: Decimal; cost_amount: Decimal; instrument_state: string | null; uses_left: Decimal | null; comment: string | null; producer_id?: Id | null })[];
  materialScope: (MaterialInfo & { empty_confirmed_at: string | null })[];
};
type Item = InventoryProps['formRowData'][number];
type HeaderDraft = { storeId: string; type: 'full' | 'partial'; comment: string };
const headerFrom = (data: InventoryProps['formData']): HeaderDraft => ({
  storeId: String(data.store_id), type: data.inventory_type, comment: data.comment ?? '',
});
const qty = (v: Decimal | null) => v == null ? '—' : Number(v).toLocaleString('uk-UA', { maximumFractionDigits: 4 });
const money = (v: Decimal) => Number(v).toLocaleString('uk-UA', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const date = (v: string | null) => v ? v.slice(0, 10).split('-').reverse().join('.') : '—';
export default function Form({ storeData, formData, formRowData, materialScope, permissions, readOnly }: InventoryProps & { readOnly: boolean }) {
  const { ask, options: confirmation, answer } = useConfirmation();
  const [picker, setPicker] = useState(false);
  const [queue, setQueue] = useState<Queued[]>([]);
  const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});
  const [search, setSearch] = useState('');
  const [pending, setPending] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [targetStatus, setTargetStatus] = useState<'draft' | 'posted'>('draft');
  const [postedLocally, setPostedLocally] = useState(false);
  const [header, setHeader] = useState<HeaderDraft>(() => headerFrom(formData));
  const [refreshRequired, setRefreshRequired] = useState(false);
  const [notice, setNotice] = useState('');
  const [errors, setErrors] = useState<string[]>([]);
  const lock = useRef(false);
  const editorRef = useRef<HTMLDivElement>(null);
  const allowedNavigation = useRef(false);
  const isPosted = postedLocally || formData.status === 'posted';
  const editable = !readOnly && !isPosted;
  const canPost = editable && permissions?.post === true;
  const wantsPost = canPost && targetStatus === 'posted';
  const backUrl = permissions?.view === false ? '/' : '/inventory';
  const value = (r: Item) => pending[String(r.id)] ?? (r.actual_fact_qty == null ? '' : String(r.actual_fact_qty));
  const countsDirty = Object.keys(pending).length > 0;
  const contextChanged = header.storeId !== String(formData.store_id) || header.type !== formData.inventory_type;
  const commentChanged = header.comment !== (formData.comment ?? '');
  const headerDirty = contextChanged || commentChanged;
  const dirty = countsDirty || headerDirty;
  const saveDisabled = busy || refreshRequired || picker || queue.length > 0 || confirmation !== null;
  // Незбережений перерахунок або коментар не блокують роботу з чернеткою.
  const actionDisabled = saveDisabled || contextChanged;
  const countDisabled = saveDisabled || contextChanged;
  const normalizedCounts = () => Object.entries(pending).map(([id, v]) => ({ id, actual_fact_qty: v === '' ? null : v.replace(',', '.') }));
  const validCount = (v: string) => /^\d{1,8}(\.\d{1,4})?$/.test(v.replace(',', '.'));
  const effectiveFact = (r: Item): Decimal | null => {
    if (!editable || r.batch_id === null || pending[String(r.id)] === undefined) return r.actual_fact_qty;
    const v = pending[String(r.id)];
    return validCount(v) ? v.replace(',', '.') : null;
  };
  const isPending = (r: Item) => editable && r.batch_id !== null && pending[String(r.id)] !== undefined;

  // Не губимо незбережені дані при виході зі сторінки.
  useEffect(() => {
    if (!editable || (!dirty && queue.length === 0)) return;
    const beforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', beforeUnload);
    const unsubscribe = router.on('before', event => {
      if (lock.current || allowedNavigation.current) return;
      const visit = event.detail.visit;
      // GET-навігація може бути повторена без повтору мутації.
      // Для інших методів зберігаємо синхронний захист оригінального запиту.
      if (visit.method !== 'get') return window.confirm('Є незбережені зміни. Залишити документ без збереження?');
      event.preventDefault();
      void ask({
        title: 'Залишити документ?',
        message: 'Є незбережені зміни. Вони будуть втрачені, якщо залишити сторінку без збереження.',
        confirmLabel: 'Вийти без збереження',
        tone: 'warning',
      }).then(confirmed => {
        if (!confirmed) return;
        allowedNavigation.current = true;
        try { router.visit(visit.url, { ...visit }); }
        finally { allowedNavigation.current = false; }
      });
      return false;
    });
    return () => {
      window.removeEventListener('beforeunload', beforeUnload);
      unsubscribe();
    };
  }, [editable, dirty, queue.length, ask]);

  useEffect(() => {
    setHeader(headerFrom(formData));
    setTargetStatus('draft');
    setPostedLocally(false);
    setPending({});
    setQueue([]);
    setPicker(false);
    setNotice('');
    setRefreshRequired(false);
    setErrors([]);
    setCollapsed({});
  }, [formData.id]);
  function change(r: Item, v: string) {
    if (!editable || lock.current || countDisabled) return;
    setPending(old => ({ ...old, [String(r.id)]: v }));
  }
  function errorMessages(e: unknown, fallback: string): string[] {
    const data = axios.isAxiosError(e) ? e.response?.data : null;
    return data?.errors ? Object.values(data.errors).flat().map(String) : [data?.message || fallback];
  }
  function reloadDraft(onSuccess: (data: InventoryProps['formData']) => void, priorErrors: string[] = []) {
    let refreshed = false;
    router.reload({
      only: ['formRowData', 'formData', 'materialScope', 'permissions'],
      onSuccess: page => {
        const data = (page.props as unknown as InventoryProps).formData;
        if (!data || String(data.id) !== String(formData.id)) return;
        refreshed = true;
        onSuccess(data);
      },
      onFinish: () => {
        if (!refreshed) {
          setRefreshRequired(true);
          setErrors([...priorErrors, 'Зміни відправлено, але не вдалося оновити дані. Оновіть сторінку перед наступною операцією.']);
        }
        lock.current = false;
        setBusy(false);
      },
    });
  }
  async function save() {
    if (!editable || lock.current || saveDisabled) return;
    if (wantsPost && contextChanged) {
      setErrors(['Спочатку збережіть зміну складу або типу в статусі «Чернетка» та виконайте перерахунок.']);
      return;
    }
    if (!dirty && !wantsPost) {
      setNotice('Чернетку збережено.');
      setErrors([]);
      return;
    }
    if (header.comment.length > 10000) {
      setErrors(['Коментар не може перевищувати 10000 символів.']);
      return;
    }
    if (contextChanged && !(await ask({
      title: 'Змінити склад або тип?',
      message: 'Усю табличну частину буде скинуто: обрані матеріали, фактичні кількості, надлишки та підтвердження відсутності. Складські залишки не зміняться.',
      confirmLabel: 'Змінити та скинути',
      tone: 'warning',
    }))) return;
    const items = normalizedCounts();
    if (!contextChanged && items.some(i => i.actual_fact_qty !== null && !validCount(i.actual_fact_qty))) {
      setErrors(['Введіть невід’ємне число (до 4 знаків після коми).']);
      return;
    }
    if (wantsPost && !(await ask({
      title: 'Провести інвентаризацію?',
      message: 'Залишки на складі буде скориговано. Після проведення документ не можна редагувати або видаляти.',
      confirmLabel: 'Провести',
      tone: 'primary',
    }))) return;
    lock.current = true;
    setBusy(true);
    setErrors([]);
    setNotice('');
    let countsSaved = false;
    let headerSaved = false;
    let failures: string[] = [];
    let postingStarted = false;
    try {
      // При зміні контексту старі фактичні значення не відправляємо.
      if (!contextChanged && countsDirty) {
        await axios.post(`/inventory/${formData.id}/counts`, { items }, { headers: { Accept: 'application/json' } });
        countsSaved = true;
      }
      if (headerDirty) {
        const payload = {
          id: formData.id,
          ...(contextChanged ? { store_id: header.storeId, inventory_type: header.type, reset_snapshot: true } : {}),
          ...(commentChanged ? { comment: header.comment.trim() || null } : {}),
        };
        await axios.post('/inventory/update', payload, { headers: { Accept: 'application/json' } });
        headerSaved = true;
      }
      if (wantsPost) {
        postingStarted = true;
        await axios.post(`/inventory/post/${formData.id}`, {}, { headers: { Accept: 'application/json' } });
        setPostedLocally(true);
        setPending({});
        setNotice('Інвентаризацію проведено.');
        router.visit(permissions?.view ? `/inventory/view/${formData.id}` : backUrl, {
          onFinish: () => { setBusy(false); lock.current = false; },
        });
        return;
      }
    } catch (e) {
      failures = errorMessages(e, postingStarted ? 'Не вдалося провести інвентаризацію.' : 'Не вдалося зберегти чернетку.');
      if (postingStarted) {
        setTargetStatus('draft');
        if (!axios.isAxiosError(e) || !e.response || e.response.status >= 500 || e.response.status === 409) {
          // Сервер міг завершити проведення до втрати відповіді. Не надсилаємо його повторно.
          setRefreshRequired(true);
          setErrors([...failures, 'Перевірте фактичний статус документа у списку інвентаризацій перед повторною спробою.']);
          lock.current = false;
          setBusy(false);
          return;
        }
        if (countsSaved || headerSaved) failures = ['Чернетку збережено, але документ не проведено.', ...failures];
      }
      if (!postingStarted && countsSaved && headerDirty && !headerSaved) failures = ['Перерахунок збережено. Зміни шапки не збережено.', ...failures];
      setErrors(failures);
    }
    if (countsSaved || headerSaved) {
      // Видаляємо локальний ввід лише після успішного оновлення з сервера.
      reloadDraft(data => {
        if (countsSaved || (headerSaved && contextChanged)) setPending({});
        if (headerSaved || !headerDirty) setHeader(headerFrom(data));
        if (headerSaved && contextChanged) { setTargetStatus('draft'); setCollapsed({}); setSearch(''); }
        if (!failures.length) setNotice('Чернетку збережено.');
      }, failures);
    } else {
      lock.current = false;
      setBusy(false);
    }
  }
  // Перед операціями з табличною частиною зберігаємо введений факт.
  // path=null використовується для підготовки відкриття підбору/редактора.
  async function mutate(path: string | null, payload: object, done: () => void, method: 'POST' | 'DELETE' = 'POST', discardCounts = false) {
    if (!editable || lock.current || contextChanged || refreshRequired) return;
    const items = discardCounts ? [] : normalizedCounts();
    if (items.some(i => i.actual_fact_qty !== null && !validCount(i.actual_fact_qty))) {
      setErrors(['Введіть невід’ємне число (до 4 знаків після коми).']);
      return;
    }
    if (path === null && items.length === 0) {
      setErrors([]);
      done();
      return;
    }
    lock.current = true;
    setBusy(true);
    setErrors([]);
    setNotice('');
    let countsSaved = false;
    try {
      if (items.length > 0) {
        await axios.post(`/inventory/${formData.id}/counts`, { items }, { headers: { Accept: 'application/json' } });
        countsSaved = true;
      }
      if (path !== null) {
        await axios.request({ method, url: `/inventory/${formData.id}/${path}`, data: payload, headers: { Accept: 'application/json' } });
        done();
      }
      reloadDraft(data => {
        if (countsSaved || discardCounts) setPending({});
        // Коментар може бути відредагований локально: не перезаписуємо його.
        if (!commentChanged) setHeader(headerFrom(data));
        if (path === null) done();
        if (countsSaved) setNotice('Перерахунок збережено.');
      });
    } catch (e) {
      const failures = errorMessages(e, 'Не вдалося зберегти дані.');
      if (countsSaved) {
        const messages = ['Перерахунок збережено, але наступну операцію не виконано.', ...failures];
        setErrors(messages);
        reloadDraft(data => {
          setPending({});
          if (!commentChanged) setHeader(headerFrom(data));
        }, messages);
      } else {
        // Якщо запис факту не вдався, введені значення залишаються на екрані.
        setErrors(failures);
        lock.current = false;
        setBusy(false);
      }
    }
  }
  function openPicker() {
    if (!editable || actionDisabled || lock.current) return;
    void mutate(null, {}, () => setPicker(true));
  }
  function selectMaterials(items: CatalogMaterial[]) {
    if (formData.inventory_type === 'partial') {
      const scope = new Set(materialScope.map(m => String(m.material_id)));
      const missing = items.filter(m => !scope.has(String(m.id)));
      if (missing.length) void mutate('materials', { material_ids: missing.map(m => m.id) }, () => setPicker(false));
      else setPicker(false);
      return;
    }
    setPicker(false); setQueue(items.map(material => ({ material })));
  }
  function saveSurplus(item: SurplusPayload) {
    void mutate('surplus', { items: [item] }, () => setQueue(old => old.slice(1)));
  }
  function openBatch(material: CatalogMaterial, row?: Item) {
    if (!editable || actionDisabled || lock.current) return;
    const initial: SurplusPayload | undefined = row ? {
      id: row.id, material_id: row.material_id, actual_qty: String(row.actual_qty ?? ''),
      actual_fact_qty: String(row.actual_fact_qty ?? ''), cost_amount: String(row.cost_amount),
      expiry_date: row.expiry_date, instrument_state: row.instrument_state,
      uses_left: row.uses_left == null ? null : String(row.uses_left), comment: row.comment,
    } : undefined;
    void mutate(null, {}, () => {
      setQueue([{ material, initial }]);
      requestAnimationFrame(() => editorRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    });
  }
  async function deleteBatch(row: Item) {
    if (!editable || actionDisabled || lock.current || row.batch_id !== null) return;
    if (!(await ask({
      title: 'Видалити партію?',
      message: 'Цей рядок надлишку буде видалено з чернетки. Складські залишки не зміняться.',
      confirmLabel: 'Видалити',
      tone: 'danger',
    }))) return;
    void mutate(`surplus/${row.id}`, {}, () => {}, 'DELETE');
  }
  async function excludeMaterial(material: CatalogMaterial) {
    if (!editable || actionDisabled || lock.current || formData.inventory_type !== 'partial') return;
    if (!materialScope.some(m => String(m.material_id) === String(material.id))) return;
    if (!(await ask({
      title: 'Виключити матеріал?',
      message: `«${material.name}» та всі його рядки перерахунку буде видалено з цієї чернетки. Складські залишки не зміняться.`,
      confirmLabel: 'Виключити',
      tone: 'danger',
    }))) return;
    void mutate('materials', { material_ids: [material.id] }, () => {
      setCollapsed(old => {
        const next = { ...old };
        delete next[String(material.id)];
        return next;
      });
    }, 'DELETE');
  }
  async function confirmEmpty(material?: CatalogMaterial) {
    if (!editable || actionDisabled || lock.current) return;
    if (formData.inventory_type === 'partial') {
      if (!material || !materialScope.some(m => String(m.material_id) === String(material.id) && !m.empty_confirmed_at) ||
          formRowData.some(r => String(r.material_id) === String(material.id))) return;
    } else if (material || formRowData.length > 0 || formData.empty_confirmed_at) return;
    const message = material
      ? `Підтверджуєте, що «${material.name}» фактично відсутній на складі?`
      : 'Підтверджуєте, що на всьому складі фактично немає матеріалів та інструментів?';
    if (!(await ask({
      title: material ? 'Підтвердити відсутність?' : 'Підтвердити порожній склад?',
      message,
      confirmLabel: 'Підтвердити',
      tone: 'primary',
    }))) return;
    void mutate('confirm-empty', material ? { material_id: material.id } : {}, () => {});
  }
  async function recount() {
    if (!editable || actionDisabled || lock.current) return;
    if (!(await ask({
      title: 'Оновити облікові залишки?',
      message: 'Фактичні кількості, надлишки та підтвердження відсутності буде скинуто. Обрані матеріали часткової інвентаризації залишаться. Складські залишки не зміняться.',
      confirmLabel: 'Оновити та скинути',
      tone: 'warning',
    }))) return;
    void mutate('recount', {}, () => { setPending({}); setCollapsed({}); }, 'POST', true);
  }
  const groups = useMemo(() => {
    const map = new Map<string, { name: string; material: CatalogMaterial; rows: Item[]; confirmed: boolean; scoped: boolean }>();
    materialScope.forEach(s => map.set(String(s.material_id), { name: s.material_name ?? `#${s.material_id}`, material: catalog(s), rows: [], confirmed: !!s.empty_confirmed_at, scoped: true }));
    formRowData.forEach(r => {
      const key = String(r.material_id);
      if (!map.has(key)) map.set(key, { name: r.material_name ?? `#${key}`, material: catalog(r), rows: [], confirmed: false, scoped: false });
      map.get(key)!.rows.push(r);
    });
    return Array.from(map.entries());
  }, [formRowData, materialScope]);
  const visible = groups.filter(([, g]) => `${g.name} ${g.material.articul ?? ''} ${g.rows.map(r => `${r.articul ?? ''} ${r.batch_id ?? ''}`).join(' ')}`.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()));
  const existing = formRowData.filter(r => r.batch_id !== null);
  const counted = existing.filter(r => effectiveFact(r) !== null).length;
  return <div className="p-4 sm:p-4 mb-0 content-data bg-content space-y-5">
    <FormHeader title={`Інвентаризація № ${formData.document_number}`} description={readOnly ? 'Перегляд документа' : 'Перерахунок складських залишків'} backUrl={backUrl} />
    <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
        <div><label htmlFor="inventory-store" className="block text-xs text-slate-500">Склад</label>{editable
          ? <select id="inventory-store" disabled={saveDisabled} value={header.storeId} onChange={e => setHeader(old => ({ ...old, storeId: e.target.value }))} className="w-full rounded-lg border-slate-200 text-sm">{storeData.map(store => <option key={store.id} value={String(store.id)}>{store.name}</option>)}</select>
          : <p className="font-semibold">{storeData.find(s => String(s.id) === String(formData.store_id))?.name ?? '—'}</p>}</div>
        <div><p className="text-xs text-slate-500">Дата</p><p className="font-semibold">{date(formData.document_date)}</p></div>
        <div><label htmlFor="inventory-type" className="block text-xs text-slate-500">Тип інвентаризації</label>{editable
          ? <select id="inventory-type" disabled={saveDisabled} value={header.type} onChange={e => setHeader(old => ({ ...old, type: e.target.value === 'full' ? 'full' : 'partial' }))} className="w-full rounded-lg border-slate-200 text-sm"><option value="partial">Часткова</option><option value="full">Повна</option></select>
          : <p className="font-semibold">{formData.inventory_type === 'full' ? 'Повна' : 'Часткова'}</p>}</div>
        <div><label htmlFor="inventory-status" className="block text-xs text-slate-500">Статус</label>{editable
          ? <select id="inventory-status" disabled={saveDisabled} value={wantsPost ? 'posted' : 'draft'} onChange={e => { setTargetStatus(e.target.value === 'posted' && canPost ? 'posted' : 'draft'); setNotice(''); setErrors([]); }} className="w-full rounded-lg border-slate-200 text-sm"><option value="draft">Чернетка</option>{canPost && <option value="posted">Проведено</option>}</select>
          : <span className={`inline-block rounded-full px-2 py-1 text-xs font-semibold ${isPosted ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>{isPosted ? 'Проведено' : 'Чернетка'}</span>}</div>
      </div>
      {editable && wantsPost && <p className="text-xs text-amber-700">Поточний статус: чернетка. Проведення відбудеться після підтвердження кнопкою внизу.</p>}
      {formData.snapshot_at && <p className="text-xs text-slate-500"> {formData.inventory_type === 'partial' ? 'Перший знімок залишків:' : 'Знімок залишків:'} {date(formData.snapshot_at)} {formData.snapshot_at.slice(11, 16)}</p>}
      <div className="text-sm"><label htmlFor="inventory-comment" className="block text-xs text-slate-500">Коментар</label>{editable
        ? <textarea id="inventory-comment" rows={2} maxLength={10000} disabled={saveDisabled} value={header.comment} onChange={e => setHeader(old => ({ ...old, comment: e.target.value }))} placeholder="Додайте коментар" className="w-full rounded-lg border-slate-200 text-sm"/>
        : <p className="whitespace-pre-wrap">{formData.comment || '—'}</p>}</div>
      {editable && contextChanged && <div role="status" className="rounded-lg bg-amber-50 text-amber-800 p-3 text-sm">Змінено склад або тип. Після збереження та підтвердження поточну табличну частину буде скинуто. До збереження показано попередні залишки.</div>}
      {editable && <div className="flex flex-wrap items-center gap-3">
        {headerDirty && <button type="button" disabled={saveDisabled} onClick={() => setHeader(headerFrom(formData))} className="text-sm text-slate-600 disabled:opacity-40">Скасувати зміни шапки</button>}
        <span role="status" className={dirty || queue.length ? 'text-sm text-amber-700' : 'text-sm text-slate-500'}>{refreshRequired ? 'Потрібно оновити сторінку' : busy ? 'Збереження...' : dirty || queue.length ? 'Є незбережені зміни' : picker ? 'Підбір матеріалів' : notice || 'Усі зміни збережено'}</span>
      </div>}
    </div>
    <div className="flex items-center justify-between"><h2 className="font-semibold text-slate-800">Матеріали ({groups.length})</h2><span className="text-sm text-slate-500">Перераховано партій: {counted} / {existing.length}</span></div>
    <div className="flex flex-wrap items-center gap-3"><input aria-label="Пошук матеріалів" placeholder="Пошук матеріалу, артикулу, партії..." value={search} onChange={e => setSearch(e.target.value)} className="rounded-lg border-slate-200 text-sm w-full max-w-md" /></div>
    {errors.length > 0 && (picker || queue.length > 0) && <div role="alert" className="rounded-lg bg-red-50 text-red-700 p-3 text-sm">{errors.map((e,i) => <p key={i}>{e}</p>)}</div>}
    {refreshRequired && <button type="button" onClick={() => window.location.reload()} className="rounded-lg border border-slate-300 px-3 py-2 text-sm">Оновити сторінку</button>}
    {editable && <div className="flex flex-wrap items-center gap-3"><button type="button" disabled={actionDisabled} onClick={openPicker} className="rounded-lg bg-teal-600 text-white px-4 py-2 text-sm disabled:opacity-50">{formData.inventory_type === 'partial' ? '+ Додати матеріали' : '+ Додати матеріал / партію'}</button><button type="button" disabled={actionDisabled} onClick={recount} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:opacity-40"><RefreshCw size={16}/> Оновити облікові залишки</button>{contextChanged && <span className="text-xs text-slate-500">Спочатку збережіть зміни складу або типу.</span>}{countsDirty && !contextChanged && <span className="text-xs text-slate-500">Перерахунок буде збережено перед наступною операцією або при натисканні «Зберегти».</span>}</div>}
    {editable && formData.inventory_type === 'partial' && <p className="text-xs text-slate-500">Спочатку додайте матеріали до області перерахунку. Для фактичних залишків без облікової партії натисніть «Додати партію» біля матеріалу.</p>}
    {formData.inventory_type === 'full' && formRowData.length === 0 && <div className="rounded-lg border border-slate-200 bg-white p-4 text-sm">
      {formData.empty_confirmed_at
        ? <span className="inline-flex items-center gap-2 text-emerald-700"><CheckCircle2 size={16}/> Відсутність залишків на складі підтверджено</span>
        : <div className="flex flex-wrap items-center gap-3"><span className="text-slate-600">{editable ? 'За обліком склад порожній. Якщо фактично залишків теж немає, підтвердьте це.' : 'Облікові залишки відсутні. Підтвердження відсутнє.'}</span>{editable && <button type="button" disabled={actionDisabled} onClick={() => confirmEmpty()} className="rounded-lg border border-teal-600 px-3 py-2 text-teal-700 disabled:opacity-40">Підтвердити порожній склад</button>}</div>}
    </div>}
    {picker && editable && <MaterialPicker inventoryId={formData.id} excluded={formData.inventory_type === 'partial' ? materialScope.map(m => String(m.material_id)) : []} busy={busy} onClose={() => setPicker(false)} onSelect={selectMaterials}/>}
    {queue.length > 0 && editable && <div ref={editorRef}><SurplusRow key={String(queue[0].initial?.id ?? 'new') + ':' + queue[0].material.id} material={queue[0].material} initial={queue[0].initial} busy={busy} onSave={saveSurplus} onCancel={() => { setQueue(old => old.slice(1)); setErrors([]); }}/></div>}
    <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
      <table className="data-table"><thead><tr><th>Матеріал / партія</th><th>Термін придатності</th><th>Облік (факт. од.)</th><th>Факт</th><th>Різниця</th><th>Ресурс за обліком</th><th>Вартість залишку, ₴</th><th>Сума різниці, ₴</th>{editable && <th>Дії</th>}</tr></thead>
      <tbody className="divide-y divide-slate-100 text-sm text-slate-800">
        {!visible.length && <tr><td colSpan={editable ? 9 : 8} className="text-center py-8 text-slate-500">{search.trim() ? 'Нічого не знайдено' : formData.inventory_type === 'partial' ? 'Матеріали ще не додано' : 'Облікові залишки відсутні'}</td></tr>}
        {visible.map(([key, group]) => <React.Fragment key={key}>
          <tr className="bg-slate-50"><td colSpan={editable ? 9 : 8}><button type="button" aria-expanded={!collapsed[key]} onClick={() => setCollapsed(old => ({ ...old, [key]: !old[key] }))} className="inline-flex items-center gap-2 font-semibold text-left py-2 mr-4">{collapsed[key] ? <ChevronRight size={16}/> : <ChevronDown size={16}/>} {group.name} <span className="text-xs font-normal text-slate-500">({group.rows.length})</span></button>{editable && <button type="button" disabled={actionDisabled} onClick={() => openBatch(group.material)} className="inline-flex items-center gap-1 text-xs text-teal-700 px-2 py-1 disabled:opacity-40"><Plus size={14}/> Додати партію</button>}{editable && formData.inventory_type === 'partial' && group.scoped && <button type="button" disabled={actionDisabled} onClick={() => excludeMaterial(group.material)} className="inline-flex items-center gap-1 text-xs text-red-600 px-2 py-1 hover:text-red-700 disabled:opacity-40"><X size={14}/> Виключити матеріал</button>}{editable && group.rows.some(r => r.batch_id !== null && value(r) === '' && pending[String(r.id)] === undefined) && <button type="button" disabled={countDisabled} className="text-xs text-teal-700 px-2 py-1 disabled:opacity-40" onClick={() => setPending(old => { const next = { ...old }; group.rows.forEach(r => { if (r.batch_id !== null && r.actual_fact_qty === null && next[String(r.id)] === undefined) next[String(r.id)] = String(r.accounting_fact_qty); }); return next; })}>Факт = облік</button>}</td></tr>
          {!collapsed[key] && (group.rows.length ? group.rows.map(r => <tr key={r.id}>
            <td><div className="pl-6">{r.batch_id === null ? <span className="text-emerald-700 font-medium">Надлишок</span> : `Партія №${r.batch_id}`}{r.is_instrument && <span className="block text-xs text-slate-500">Інструмент</span>}{r.batch_id === null && r.is_instrument && r.instrument_state && <span className="block text-xs text-slate-500">{r.instrument_state === 'new' ? 'Новий' : r.instrument_state === 'known' ? `Ресурс: ${qty(r.uses_left)}` : 'Ресурс невідомий'}</span>}{r.batch_id === null && r.comment && <span className="block text-xs text-slate-500">{r.comment}</span>}{r.articul && <span className="block text-xs text-slate-500">{r.articul}</span>}</div></td>
            <td>{date(r.expiry_date)}</td><td>{qty(r.accounting_fact_qty)} {r.fact_unit_name ?? ''}</td><td>{editable && r.batch_id !== null ? (r.is_instrument ? <select aria-label={`Факт партії ${r.batch_id}`} disabled={countDisabled} value={value(r) === '' ? '' : String(Number(value(r)))} onChange={e => change(r,e.target.value)} className="rounded-lg border-slate-200 text-sm"><option value="">—</option><option value="0">0</option><option value="1">1</option></select> : <input aria-label={`Факт партії ${r.batch_id}`} disabled={countDisabled} inputMode="decimal" value={value(r)} placeholder="—" onChange={e => change(r,e.target.value)} className="w-28 rounded-lg border-slate-200 text-sm" />) : qty(r.actual_fact_qty)}</td><td>{effectiveFact(r) === null ? '—' : qty(Number(effectiveFact(r))-Number(r.accounting_fact_qty))}</td><td>{qty(r.accounting_uses_left)}</td><td>{money(r.accounting_cost_left)}</td><td>{isPending(r) ? <span className="text-xs text-slate-500" title="Сума буде розрахована після збереження">—</span> : r.actual_fact_qty === null ? '—' : money(r.batch_id === null ? r.cost_amount : -Number(r.cost_amount))}</td>
            {editable && <td>{r.batch_id === null && <div className="flex items-center gap-2"><button type="button" title="Редагувати партію" aria-label="Редагувати партію" disabled={actionDisabled} onClick={() => openBatch(group.material, r)} className="p-2 rounded text-teal-700 hover:bg-teal-50 disabled:opacity-40"><Pencil size={16}/></button><button type="button" title="Видалити партію" aria-label="Видалити партію" disabled={actionDisabled} onClick={() => deleteBatch(r)} className="p-2 rounded text-red-600 hover:bg-red-50 disabled:opacity-40"><Trash2 size={16}/></button></div>}</td>}
          </tr>) : <tr><td colSpan={editable ? 9 : 8} className="pl-8 text-slate-500">{group.confirmed
            ? <span className="inline-flex items-center gap-2 text-emerald-700"><CheckCircle2 size={16}/> Відсутність залишків підтверджено</span>
            : <div className="flex flex-wrap items-center gap-3"><span>Облікові залишки відсутні</span>{editable && formData.inventory_type === 'partial' && <button type="button" disabled={actionDisabled} onClick={() => confirmEmpty(group.material)} className="rounded-lg border border-teal-600 px-3 py-1.5 text-teal-700 disabled:opacity-40">Підтвердити відсутність</button>}</div>}</td></tr>)}
        </React.Fragment>)}
      </tbody></table>
    </div>
    {editable && <p className="text-xs text-slate-500">Порожнє фактичне значення означає, що партію ще не перераховано. Нуль означає відсутність. Різниця оновлюється одразу, сума — після збереження. Надлишки додаються окремо.</p>}
    {errors.length > 0 && !picker && queue.length === 0 && <div role="alert" className="rounded-lg bg-red-50 text-red-700 p-3 text-sm">{errors.map((e,i) => <p key={i}>{e}</p>)}</div>}
    {editable && wantsPost && <p className="text-sm text-amber-700">Документ залишається чернеткою до успішного проведення. Після проведення редагування неможливе.</p>}
    {editable && <StickyFormFooter
      backUrl={backUrl}
      backLabel="Повернутись"
      saveLabel={wantsPost ? 'Провести' : 'Зберегти'}
      processingLabel={wantsPost ? 'Проведення...' : 'Збереження...'}
      successMessage="Чернетку збережено."
      processing={busy}
      disabled={saveDisabled}
      recentlySuccessful={!dirty && !wantsPost && notice === 'Чернетку збережено.'}
      onSave={(event: React.MouseEvent<HTMLButtonElement>) => { event.preventDefault(); void save(); }}
    />}
    {postedLocally && <p role="status" className="text-emerald-700 text-sm">Інвентаризацію проведено. <a href={permissions?.view ? `/inventory/view/${formData.id}` : backUrl} className="underline">Перейти далі</a></p>}
    <ConfirmDialog options={confirmation} answer={answer} />
  </div>;
}
