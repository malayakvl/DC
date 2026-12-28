import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import axios from 'axios';
import {
  ArrowRight,
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  Plus,
  RefreshCw,
  Trash2,
} from 'lucide-react';
import FormHeader from '../../../Components/Common/FormHeader';
import StickyFormFooter from '../../../Components/Common/StickyFormFooter';
import ConfirmDialog, { useConfirmation } from '../../Inventory/Partials/ConfirmDialog';
import MaterialPicker from './MaterialPicker';
import BatchPicker from './BatchPicker';
import {
  baseUrl,
  endpoints,
  jsonHeaders,
  headerFrom,
  rowsFrom,
  formFingerprint,
  payload,
  validateRows,
  messageList,
  qty,
  money,
  date,
  validQuantity,
  quantityUnits,
  type TransferProps,
  type Header,
  type Row,
  type Id,
  type Material,
  type Mode,
  type BatchSelection,
  type Preview,
  type MovementBatch,
  type Store,
} from './model';

const fieldClass =
  'mt-1 block w-full rounded-lg border-slate-200 text-sm focus:border-teal-500 focus:ring-teal-500';
const buttonClass =
  'inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed';
const primaryClass =
  'inline-flex items-center gap-2 rounded-lg bg-teal-600 px-4 py-2 text-sm font-medium text-white hover:bg-teal-700 disabled:opacity-50 disabled:cursor-not-allowed';

function requestErrors(error: unknown, fallback: string): string[] {
  const data = axios.isAxiosError(error) ? error.response?.data : null;
  const messages = messageList(data?.errors);
  return messages.length
    ? messages
    : messageList(data?.message).length
      ? messageList(data?.message)
      : [fallback];
}

function uncertain(error: unknown): boolean {
  return (
    !axios.isAxiosError(error) ||
    !error.response ||
    error.response.status >= 500 ||
    error.response.status === 409
  );
}

export default function Form({
  storeFromData,
  storeToData,
  formData,
  formRowData,
  permissions,
  mode,
}: TransferProps & { mode: Mode }) {
  const { ask, options: confirmation, answer } = useConfirmation();
  const [header, setHeader] = useState<Header>(() => headerFrom(formData));
  const [rows, setRows] = useState<Row[]>(() =>
    rowsFrom(formRowData, formData.status === 'posted')
  );
  const [baseline, setBaseline] = useState(() =>
    formFingerprint(headerFrom(formData), rowsFrom(formRowData, formData.status === 'posted'))
  );
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);
  const [notice, setNotice] = useState('');
  const [refreshRequired, setRefreshRequired] = useState(false);
  const [createdId, setCreatedId] = useState<Id | null>(null);
  const [postedLocally, setPostedLocally] = useState(false);
  const [picker, setPicker] = useState(false);
  const [batchKey, setBatchKey] = useState<string | null>(null);
  const [expanded, setExpanded] = useState<Record<string, boolean>>({});
  const [search, setSearch] = useState('');
  const [preview, setPreview] = useState<Preview | null>(null);
  const lock = useRef(false);
  const allowedNavigation = useRef(false);
  const nextKey = useRef(0);

  const id = formData.id;
  const creating = mode === 'create' && id === null;
  const posted = formData.status === 'posted';
  const editable =
    mode !== 'view' &&
    !posted &&
    !postedLocally &&
    createdId === null &&
    (creating ? permissions.create === true : permissions.edit === true);
  const canPost = editable && !creating && permissions.post === true;
  const backUrl = permissions.view ? baseUrl : '/';
  const dirty = formFingerprint(header, rows) !== baseline;
  const sourceChanged = !creating && header.from !== String(formData.store_from_id ?? '');
  const disabled = busy || refreshRequired || confirmation !== null || picker || batchKey !== null;
  const readyToPost =
    canPost && !dirty && rows.length > 0 && preview?.can_post === true && !disabled;
  const canStartPost = canPost && !dirty && rows.length > 0 && !disabled;
  const source = storeFromData.find((s) => String(s.id) === header.from);
  // storeFromData містить лише склади поточної філії та (для власника) головний.
  function destinationsFor(from?: Store): Store[] {
    return storeToData.filter((to) => {
      if (!from) return true;
      if (String(to.id) === String(from.id)) return false;
      if (from.filial_id !== null) return true;
      return (
        to.filial_id !== null &&
        storeFromData.some(
          (local) => local.filial_id !== null && String(local.id) === String(to.id)
        )
      );
    });
  }
  const destinationOptions = destinationsFor(source);
  const destination = destinationOptions.find((s) => String(s.id) === header.to);
  const hasPair = storeFromData.some((from) => destinationsFor(from).length > 0);
  const batchRow = rows.find((row) => row.key === batchKey);

  useEffect(() => {
    const nextHeader = headerFrom(formData);
    const nextRows = rowsFrom(formRowData, formData.status === 'posted');
    setHeader(nextHeader);
    setRows(nextRows);
    setBaseline(formFingerprint(nextHeader, nextRows));
    setPreview(null);
    setNotice('');
    setErrors([]);
    setRefreshRequired(false);
    setCreatedId(null);
    setPostedLocally(false);
    setExpanded({});
    setSearch('');
    setPicker(false);
    setBatchKey(null);
  }, [formData.id, mode]);

  // Захист незбереженої чернетки — та сама поведінка, що в інвентаризації.
  useEffect(() => {
    if (!editable || !dirty) return;
    const beforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', beforeUnload);

    const unsubscribe = router.on('before', (event) => {
      if (lock.current || allowedNavigation.current) return;
      const visit = event.detail.visit;
      if (visit.method !== 'get')
        return window.confirm('Є незбережені зміни. Залишити документ без збереження?');
      event.preventDefault();
      void ask({
        title: 'Залишити документ?',
        message: 'Незбережені зміни будуть втрачені.',
        confirmLabel: 'Вийти без збереження',
        tone: 'warning',
      }).then((confirmed) => {
        if (!confirmed) return;
        allowedNavigation.current = true;
        try {
          router.visit(visit.url, { ...visit });
        } finally {
          allowedNavigation.current = false;
        }
      });
      return false;
    });

    return () => {
      window.removeEventListener('beforeunload', beforeUnload);
      unsubscribe();
    };
  }, [editable, dirty, ask]);

  function invalidatePlan() {
    setPreview(null);
    setErrors([]);
    setNotice('');
  }

  async function changeSource(value: string) {
    if (disabled || !editable || value === header.from) return;
    if (
      rows.length &&
      !(await ask({
        title: 'Змінити склад відправлення?',
        message:
          'Поточні матеріали та вибрані партії буде скинуто. Складські залишки не зміняться. Зміни набудуть чинності після збереження чернетки.',
        confirmLabel: 'Змінити склад',
        tone: 'warning',
      }))
    )
      return;

    const nextSource = storeFromData.find((s) => String(s.id) === value);
    const allowedDestinations = destinationsFor(nextSource);
    setHeader((old) => ({
      ...old,
      from: value,
      to: allowedDestinations.some((s) => String(s.id) === old.to) ? old.to : '',
    }));
    setRows([]);
    setExpanded({});
    invalidatePlan();
  }

  function changeHeader<K extends keyof Header>(key: K, value: Header[K]) {
    setHeader((old) => ({ ...old, [key]: value }));
    invalidatePlan();
  }

  function addMaterials(materials: Material[]) {
    setRows((old) => {
      const existing = new Set(old.map((row) => String(row.material.id)));
      return [
        ...old,
        ...materials
          .filter((material) => {
            const key = String(material.id);
            if (existing.has(key)) return false;
            existing.add(key);
            return true;
          })
          .map((material) => ({
            key: `new-${++nextKey.current}`,
            material,
            fact_qty: '',
            batches: [],
            movementBatches: [],
            qty: null,
            cost_amount: null,
          })),
      ];
    });
    setPicker(false);
    invalidatePlan();
  }

  function changeQuantity(key: string, value: string) {
    setRows((old) => old.map((row) => (row.key === key ? { ...row, fact_qty: value } : row)));
    invalidatePlan();
  }

  function removeRow(key: string) {
    setRows((old) => old.filter((row) => row.key !== key));
    invalidatePlan();
  }

  function applyBatches(batches: BatchSelection[]) {
    if (batchKey === null) return;
    setRows((old) => old.map((row) => (row.key === batchKey ? { ...row, batches } : row)));
    setExpanded((old) => ({ ...old, [batchKey]: true }));
    setBatchKey(null);
    invalidatePlan();
  }

  function validate(): string[] {
    const messages: string[] = [];
    if (!header.from || !header.to) messages.push('Оберіть обидва склади.');
    else if (header.from === header.to)
      messages.push('Склади відправлення та отримання повинні відрізнятися.');
    if (!source || !destination) messages.push('Оберіть доступні склади.');
    if (header.comment.length > 10000)
      messages.push('Коментар не може перевищувати 10000 символів.');
    if (!creating) messages.push(...validateRows(rows));
    return Array.from(new Set(messages));
  }

  function startAction() {
    lock.current = true;
    setBusy(true);
    setErrors([]);
    setNotice('');
  }

  function finishAction() {
    lock.current = false;
    setBusy(false);
  }

  function reloadSavedDraft() {
    let refreshed = false;
    router.reload({
      only: ['formData', 'formRowData', 'storeFromData', 'storeToData', 'permissions'],
      onSuccess: (page) => {
        const data = page.props as unknown as TransferProps;
        if (!data.formData || String(data.formData.id) !== String(id)) return;
        const nextHeader = headerFrom(data.formData);
        const nextRows = rowsFrom(data.formRowData, data.formData.status === 'posted');
        setHeader(nextHeader);
        setRows(nextRows);
        setBaseline(formFingerprint(nextHeader, nextRows));
        setExpanded({});
        setNotice('Чернетку збережено.');
        refreshed = true;
      },
      onFinish: () => {
        if (!refreshed) {
          setRefreshRequired(true);
          setErrors([
            'Чернетку збережено, але не вдалося оновити дані. Оновіть сторінку перед наступною операцією.',
          ]);
        }
        finishAction();
      },
    });
  }

  async function save() {
    if (!editable || disabled || lock.current) return;
    if (!creating && !dirty) {
      setNotice('Усі зміни збережено.');
      return;
    }

    const messages = validate();
    if (messages.length) {
      setErrors(messages);
      return;
    }

    startAction();
    setPreview(null);
    try {
      const body = creating ? payload(header, []) : { id, ...payload(header, rows) };

      const { data } = await axios.post<{ id: Id }>(endpoints.update, body, {
        headers: jsonHeaders,
      });

      if (creating) {
        // Створення має лише права поточної філії. Для міжфіліального
        // документа точні права надасть реєстр після створення.
        setCreatedId(data.id);
        setBaseline(formFingerprint(header, rows));
        const sameFilial =
          source &&
          destination &&
          (source.filial_id === null ||
            destination.filial_id === null ||
            String(source.filial_id) === String(destination.filial_id));
        const url =
          sameFilial && permissions.edit
            ? endpoints.edit(data.id)
            : sameFilial && permissions.view
              ? endpoints.view(data.id)
              : permissions.view
                ? baseUrl
                : null;
        if (url) {
          router.visit(url, { onFinish: finishAction });
          return;
        }
        finishAction();
        return;
      }

      reloadSavedDraft();
    } catch (e) {
      const messages = requestErrors(
        e,
        creating ? 'Не вдалося створити документ.' : 'Не вдалося зберегти чернетку.'
      );
      if (uncertain(e)) {
        setRefreshRequired(true);
        messages.push(
          'Результат операції невідомий. Перевірте реєстр або оновіть документ перед повторною спробою.'
        );
      }
      setErrors(messages);
      finishAction();
    }
  }

  async function checkStock() {
    if (!editable || !id || dirty || disabled || lock.current || !rows.length) return;
    startAction();
    setPreview(null);

    try {
      const { data } = await axios.post<Preview>(
        endpoints.preview(id),
        {},
        { headers: jsonHeaders }
      );
      setPreview(data);
      if (!data.can_post) {
        const messages = messageList(data.errors);
        setErrors(messages.length ? messages : ['Недостатньо залишків або партії недоступні.']);
      } else {
        setNotice('Перевірку залишків пройдено.');
      }
    } catch (e) {
      if (axios.isAxiosError(e) && e.response?.status === 409) setRefreshRequired(true);
      setErrors(requestErrors(e, 'Не вдалося перевірити залишки.'));
    } finally {
      finishAction();
    }
  }

  async function postDocument() {
    if (!canStartPost || !id || lock.current) return;

    // eslint-disable-next-line @typescript-eslint/ban-ts-comment
    // @ts-expect-error
    if (!preview?.can_post && !(await checkStock())) {
      return;
    }

    const confirmed = await ask({
      title: 'Провести переміщення?',
      message:
        'Матеріали та інструменти буде знято зі складу відправлення і зараховано на склад отримання. Проведений документ не можна редагувати або видаляти.',
      confirmLabel: 'Провести',
      tone: 'primary',
    });
    if (!confirmed) return;

    startAction();
    try {
      // Сервер повторно рахує план під блокуванням. Preview не резервує залишки.
      await axios.post(endpoints.post(id), {}, { headers: jsonHeaders });
      setPostedLocally(true);
      setPreview(null);
      setNotice('Переміщення проведено.');
      router.visit(permissions.view ? endpoints.view(id) : backUrl, { onFinish: finishAction });
    } catch (e) {
      setPreview(null);
      const messages = requestErrors(e, 'Не вдалося провести переміщення.');
      if (uncertain(e)) {
        setRefreshRequired(true);
        messages.push('Перевірте фактичний статус документа перед повторною спробою.');
      }
      setErrors(messages);
      finishAction();
    }
  }

  async function deleteDocument() {
    if (!editable || !permissions.delete || !id || disabled || lock.current) return;
    if (
      !(await ask({
        title: 'Видалити чернетку?',
        message: `Переміщення № ${formData.transfer_number} та всі його рядки буде видалено. Складські залишки не зміняться.`,
        confirmLabel: 'Видалити',
        tone: 'danger',
      }))
    )
      return;

    startAction();
    try {
      await axios.delete(endpoints.destroy(id), { headers: jsonHeaders });
      setRefreshRequired(true);
      setNotice('Чернетку видалено.');
      router.visit(backUrl, { onFinish: finishAction });
    } catch (e) {
      if (uncertain(e)) setRefreshRequired(true);
      setErrors(requestErrors(e, 'Не вдалося видалити чернетку.'));
      finishAction();
    }
  }

  function getBatchDetails(row: Row, index: number): { items: MovementBatch[]; planned: boolean } {
    if (posted) return { items: row.movementBatches, planned: false };
    const planned = preview?.can_post ? preview.items[index] : null;
    if (
      planned &&
      String(planned.material_id) === String(row.material.id) &&
      quantityUnits(planned.fact_qty) === quantityUnits(row.fact_qty)
    ) {
      return { items: planned.batches, planned: true };
    }
    return { items: row.batches, planned: false };
  }

  const title = creating
    ? 'Створення переміщення'
    : `Переміщення № ${formData.transfer_number ?? '—'}`;
  const status = posted || postedLocally ? 'posted' : 'draft';
  const visible = rows
    .map((row, index) => ({ row, index }))
    .filter(({ row }) =>
      `${row.material.name} ${row.material.articul ?? ''}`
        .toLocaleLowerCase()
        .includes(search.trim().toLocaleLowerCase())
    );

  return (
    <div className="p-4 sm:p-4 mb-0 content-data bg-content space-y-5">
      <FormHeader
        title={title}
        description={
          creating
            ? 'Налаштування нового документа'
            : mode === 'view'
              ? 'Перегляд документа'
              : 'Переміщення матеріалів між складами'
        }
        backUrl={backUrl}
      />

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
        <div className="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)_auto_auto] gap-4 items-center">
          <label className="block text-sm font-medium text-slate-700">
            Склад відправлення {editable && <span className="text-rose-500">*</span>}
            {editable ? (
              <select
                className={fieldClass}
                value={header.from}
                disabled={disabled}
                onChange={(e) => void changeSource(e.target.value)}
              >
                <option value="">Оберіть склад</option>
                {storeFromData.map((store) => (
                  <option key={store.id} value={String(store.id)}>
                    {store.name}
                  </option>
                ))}
              </select>
            ) : (
              <span className="block mt-1 font-semibold">
                {formData.store_from_name ?? source?.name ?? '—'}
              </span>
            )}
          </label>
          <ArrowRight size={20} className="hidden lg:block mt-5 text-teal-600" aria-hidden="true" />
          <label className="block text-sm font-medium text-slate-700">
            Склад отримання {editable && <span className="text-rose-500">*</span>}
            {editable ? (
              <select
                className={fieldClass}
                value={header.to}
                disabled={disabled}
                onChange={(e) => changeHeader('to', e.target.value)}
              >
                <option value="">Оберіть склад</option>
                {destinationOptions.map((store) => (
                  <option key={store.id} value={String(store.id)}>
                    {store.name}
                  </option>
                ))}
              </select>
            ) : (
              <span className="block mt-1 font-semibold">
                {formData.store_to_name ?? destination?.name ?? '—'}
              </span>
            )}
          </label>
          {!creating && (
            <div>
              <p className="text-xs text-slate-500">Дата документа</p>
              <p className="text-sm font-semibold whitespace-nowrap mt-1">
                {date(formData.transfer_date)}
              </p>
            </div>
          )}
          <label className="block text-sm font-medium text-slate-700">
            Статус
            {mode !== 'view' && !posted && !postedLocally ? (
              <select
                className={fieldClass}
                value={status}
                disabled={!canStartPost}
                onChange={(e) => {
                  if (e.target.value === 'posted') void postDocument();
                }}
              >
                <option value="draft">Чернетка</option>
                {!creating && canPost && <option value="posted">Проведено</option>}
              </select>
            ) : (
              <span
                className={`inline-flex mt-1 rounded-full px-2 py-1 text-xs font-medium ${status === 'posted' ? 'bg-teal-50 text-teal-700' : 'bg-slate-100 text-slate-600'}`}
              >
                {status === 'posted' ? 'Проведено' : 'Чернетка'}
              </span>
            )}
          </label>
        </div>

        <label className="block text-sm font-medium text-slate-700">
          Коментар
          {editable ? (
            <textarea
              rows={2}
              maxLength={10000}
              disabled={disabled}
              value={header.comment}
              onChange={(e) => changeHeader('comment', e.target.value)}
              placeholder="Додайте коментар"
              className={fieldClass}
            />
          ) : (
            <span className="block text-sm font-normal whitespace-pre-wrap text-slate-800 mt-1">
              {header.comment || '—'}
            </span>
          )}
        </label>

        {creating && !hasPair && (
          <p className="text-sm text-amber-700">
            Для створення переміщення потрібні два різні доступні склади.
          </p>
        )}
        {creating && editable && (
          <p className="text-xs text-slate-500">
            Номер і дата формуються автоматично. Матеріали додаються після створення чернетки.
          </p>
        )}
        {sourceChanged && editable && (
          <p className="text-sm text-amber-700">
            Збережіть новий склад відправлення перед підбором матеріалів або партій.
          </p>
        )}
        {!creating && editable && (
          <p role="status" className={dirty ? 'text-sm text-amber-700' : 'text-sm text-slate-500'}>
            {refreshRequired
              ? 'Потрібно оновити документ'
              : busy
                ? 'Зачекайте...'
                : dirty
                  ? 'Є незбережені зміни'
                  : notice || 'Усі зміни збережено'}
          </p>
        )}
        {posted && formData.posted_at && (
          <p className="text-xs text-slate-500">Проведено: {date(formData.posted_at)}</p>
        )}
      </div>

      {createdId !== null && (
        <div
          role="status"
          className="rounded-lg border border-teal-200 bg-teal-50 text-teal-800 p-4 text-sm"
        >
          Чернетку створено (ID {createdId}).{' '}
          {permissions.view && (
            <Link className="underline" href={baseUrl}>
              Перейти до реєстру
            </Link>
          )}
        </div>
      )}

      {postedLocally && !posted && (
        <div
          role="status"
          className="rounded-lg border border-teal-200 bg-teal-50 text-teal-800 p-4 text-sm"
        >
          Переміщення проведено.{' '}
          <Link href={permissions.view && id ? endpoints.view(id) : backUrl} className="underline">
            Перейти до документа
          </Link>
        </div>
      )}

      {errors.length > 0 && (
        <div
          role="alert"
          className="rounded-lg border border-rose-200 bg-rose-50 text-rose-700 p-3 text-sm space-y-1"
        >
          {errors.map((message, i) => (
            <p key={i}>{message}</p>
          ))}
        </div>
      )}

      {refreshRequired && (
        <div className="flex gap-2">
          <button type="button" onClick={() => window.location.reload()} className={buttonClass}>
            <RefreshCw size={16} />
            Оновити сторінку
          </button>
          {permissions.view && (
            <Link href={baseUrl} className={buttonClass}>
              До реєстру
            </Link>
          )}
        </div>
      )}

      {!creating && !postedLocally && (
        <>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="font-semibold text-slate-800">Матеріали ({rows.length})</h2>
            <div className="flex flex-wrap items-center gap-2">
              {editable && (
                <>
                  <button
                    type="button"
                    disabled={disabled || sourceChanged}
                    onClick={() => setPicker(true)}
                    className={primaryClass}
                  >
                    <Plus size={16} />
                    Додати матеріали
                  </button>
                  <button
                    type="button"
                    disabled={disabled || dirty || !rows.length}
                    onClick={() => void checkStock()}
                    className={buttonClass}
                  >
                    <RefreshCw size={16} />
                    Перевірити залишки
                  </button>
                  {permissions.delete && (
                    <button
                      type="button"
                      disabled={disabled}
                      onClick={() => void deleteDocument()}
                      className={`${buttonClass} text-rose-600 hover:bg-rose-50`}
                    >
                      <Trash2 size={16} />
                      Видалити чернетку
                    </button>
                  )}
                </>
              )}
              {mode === 'view' && !posted && permissions.edit && id && (
                <Link href={endpoints.edit(id)} className={buttonClass}>
                  Редагувати
                </Link>
              )}
            </div>
          </div>

          {editable && dirty && rows.length > 0 && !sourceChanged && (
            <p className="text-xs text-slate-500">
              Збережіть чернетку, щоб перевірити актуальні залишки.
            </p>
          )}
          {rows.length > 0 && (
            <input
              aria-label="Пошук у документі"
              placeholder="Пошук матеріалу або артикулу..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="rounded-lg border-slate-200 text-sm w-full max-w-md"
            />
          )}

          <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table className="data-table">
              <thead>
                <tr>
                  <th>Матеріал / інструмент</th>
                  <th>Фактична кількість</th>
                  <th>Кількість упаковок</th>
                  <th>Партії</th>
                  <th>Собівартість</th>
                  {editable && <th>Дії</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-sm text-slate-800">
                {!visible.length && (
                  <tr>
                    <td colSpan={editable ? 6 : 5} className="text-center py-8 text-slate-500">
                      {search.trim() ? 'Нічого не знайдено' : 'Матеріали ще не додано'}
                    </td>
                  </tr>
                )}
                {visible.map(({ row, index }) => {
                  const details = getBatchDetails(row, index);
                  const valid = validQuantity(row.fact_qty, row.material.is_instrument);
                  const localSelection = row.batches.length > 0;
                  return (
                    <React.Fragment key={row.key}>
                      <tr>
                        <td>
                          <div className="font-medium text-slate-800">{row.material.name}</div>
                          <div className="text-xs text-slate-500 mt-1">
                            {[
                              row.material.articul,
                              row.material.is_instrument ? 'Інструмент' : null,
                            ]
                              .filter(Boolean)
                              .join(' · ')}
                          </div>
                          {editable && row.material.fact_qty_left != null && (
                            <div className="text-xs text-slate-500 mt-1">
                              Залишок при підборі: {qty(row.material.fact_qty_left)}{' '}
                              {row.material.fact_unit_name ?? ''}
                            </div>
                          )}
                        </td>
                        <td>
                          <div className="flex items-center gap-2 whitespace-nowrap">
                            {editable ? (
                              <input
                                aria-label={`Кількість: ${row.material.name}`}
                                inputMode={row.material.is_instrument ? 'numeric' : 'decimal'}
                                value={row.fact_qty}
                                disabled={disabled || sourceChanged}
                                aria-invalid={row.fact_qty !== '' && !valid}
                                onChange={(e) => changeQuantity(row.key, e.target.value)}
                                className={`w-28 rounded-lg text-sm ${row.fact_qty !== '' && !valid ? 'border-rose-400' : 'border-slate-200'}`}
                                placeholder="0"
                              />
                            ) : (
                              <span className="font-medium tabular-nums">{qty(row.fact_qty)}</span>
                            )}
                            <span className="text-xs text-slate-500">
                              {row.material.fact_unit_name ??
                                (row.material.is_instrument ? 'шт.' : '')}
                            </span>
                          </div>
                        </td>
                        <td>{posted ? `${qty(row.qty)} ${row.material.unit_name ?? ''}` : '—'}</td>
                        <td>
                          <div className="flex flex-col items-start gap-1">
                            {editable && (
                              <button
                                type="button"
                                disabled={disabled || sourceChanged || !valid}
                                className="inline-flex items-center gap-1 text-teal-700 text-sm font-medium hover:underline disabled:opacity-40"
                                title="Обрати спосіб підбору партій"
                                onClick={() => setBatchKey(row.key)}
                              >
                                {localSelection ? 'Ручний підбір' : 'Автопідбір'}
                                <ChevronDown size={13} />
                              </button>
                            )}
                            {!editable && !posted && (
                              <span>{localSelection ? 'Ручний підбір' : 'Автопідбір'}</span>
                            )}
                            {details.items.length > 0 && (
                              <button
                                type="button"
                                aria-expanded={!!expanded[row.key]}
                                className="inline-flex items-center gap-1 text-xs text-slate-600 hover:text-teal-700"
                                onClick={() =>
                                  setExpanded((old) => ({ ...old, [row.key]: !old[row.key] }))
                                }
                              >
                                {expanded[row.key] ? (
                                  <ChevronDown size={15} />
                                ) : (
                                  <ChevronRight size={15} />
                                )}
                                {details.planned ? 'План' : posted ? 'Переміщено' : 'Обрано'}:{' '}
                                {details.items.length}
                              </button>
                            )}
                          </div>
                        </td>
                        <td className="tabular-nums">{posted ? money(row.cost_amount) : '—'}</td>
                        {editable && (
                          <td>
                            <button
                              type="button"
                              disabled={disabled}
                              aria-label={`Виключити ${row.material.name}`}
                              title="Виключити позицію"
                              onClick={() => removeRow(row.key)}
                              className="actn-btns text-rose-600 hover:bg-rose-50 disabled:opacity-40"
                            >
                              <Trash2 size={16} />
                            </button>
                          </td>
                        )}
                      </tr>
                      {expanded[row.key] && details.items.length > 0 && (
                        <tr className="bg-slate-50">
                          <td colSpan={editable ? 6 : 5} className="p-3">
                            <div className="ml-4 border border-slate-200 rounded-lg bg-white overflow-x-auto">
                              <table className="data-table">
                                <thead>
                                  <tr>
                                    <th>Партія відправлення</th>
                                    <th>Фактична кількість</th>
                                    {posted && (
                                      <>
                                        <th>Термін придатності</th>
                                        <th>Передано ресурсу</th>
                                        <th>Собівартість</th>
                                      </>
                                    )}
                                  </tr>
                                </thead>
                                <tbody>
                                  {details.items.map((batch) => (
                                    <tr key={batch.batch_id}>
                                      <td>#{batch.batch_id}</td>
                                      <td>
                                        {qty(batch.fact_qty)} {row.material.fact_unit_name ?? ''}
                                      </td>
                                      {posted && (
                                        <>
                                          <td>{date(batch.expiry_date)}</td>
                                          <td>
                                            {row.material.is_instrument ? qty(batch.uses_qty) : '—'}
                                          </td>
                                          <td>{money(batch.cost_amount)}</td>
                                        </>
                                      )}
                                    </tr>
                                  ))}
                                </tbody>
                              </table>
                            </div>
                          </td>
                        </tr>
                      )}
                    </React.Fragment>
                  );
                })}
              </tbody>
            </table>
          </div>

          {editable && preview?.can_post && !dirty && (
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm text-teal-800">
              <div className="flex items-center gap-2">
                <CheckCircle2 size={18} />
                <span>Залишків достатньо. Перед проведенням їх буде перевірено повторно.</span>
              </div>
              {canPost && (
                <button
                  type="button"
                  disabled={!readyToPost}
                  className={primaryClass}
                  onClick={() => void postDocument()}
                >
                  Провести
                </button>
              )}
            </div>
          )}
          {editable && !preview?.can_post && canPost && (
            <p className="text-xs text-slate-500">
              Для проведення збережіть чернетку та перевірте залишки.
            </p>
          )}
        </>
      )}

      {editable && (
        <StickyFormFooter
          backUrl={backUrl}
          backLabel="Повернутись"
          saveLabel={creating ? 'Створити чернетку' : 'Зберегти'}
          processingLabel={creating ? 'Створення...' : 'Зачекайте...'}
          successMessage="Чернетку збережено."
          processing={busy}
          // disabled={disabled || (creating && !hasPair)}
          recentlySuccessful={!creating && !dirty && notice === 'Чернетку збережено.'}
          onSave={(event: React.MouseEvent<HTMLButtonElement>) => {
            event.preventDefault();
            void save();
          }}
        />
      )}

      {picker && editable && id && (
        <MaterialPicker
          transferId={id}
          excluded={rows.map((row) => String(row.material.id))}
          onClose={() => setPicker(false)}
          onSelect={addMaterials}
        />
      )}
      {batchRow && editable && id && (
        <BatchPicker
          transferId={id}
          row={batchRow}
          onClose={() => setBatchKey(null)}
          onSelect={applyBatches}
        />
      )}
      <ConfirmDialog options={confirmation} answer={answer} />
    </div>
  );
}
