/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { esc, uid } from '../utils.js';

const FIELD_TYPES = ['text', 'email', 'tel', 'url', 'number', 'textarea', 'select', 'radio', 'checkbox', 'date', 'hidden', 'html'].map((v) => ({ value: v, label: v === 'html' ? 'HTML / text' : v.charAt(0).toUpperCase() + v.slice(1) }));

const fieldName = (f) => {
  const n = String(f.name || '').toLowerCase().replace(/[^a-z0-9_-]/g, '');
  return n || 'field_' + String(f.id || 'x').replace(/[^a-z0-9]/gi, '');
};

function fieldHtml(f, idp) {
  const name = fieldName(f);
  const id = `${idp}-${name}`;
  const req = f.required ? ' required' : '';
  const ph = f.placeholder ? ` placeholder="${esc(f.placeholder)}"` : '';
  const label = f.label && f.type !== 'hidden' && f.type !== 'html' ? `<label class="flx-form__label" for="${id}">${esc(f.label)}${f.required ? '<span class="flx-form__req">*</span>' : ''}</label>` : '';
  const opts = String(f.options || '').split('\n').map((o) => o.trim()).filter(Boolean);
  let input = '';
  switch (f.type) {
    case 'textarea':
      input = `<textarea class="flx-form__input" id="${id}" name="${name}" rows="${parseInt(f.rows, 10) || 5}"${ph}${req}>${esc(f.default || '')}</textarea>`;
      break;
    case 'select':
      input = `<select class="flx-form__input" id="${id}" name="${name}"${req}>${f.placeholder ? `<option value="">${esc(f.placeholder)}</option>` : ''}${opts.map((o) => `<option${o === f.default ? ' selected' : ''}>${esc(o)}</option>`).join('')}</select>`;
      break;
    case 'radio':
    case 'checkbox':
      input = `<div class="flx-form__choices" role="group" id="${id}">${opts.map((o) => `<label class="flx-form__choice"><input type="${f.type}" name="${name}${f.type === 'checkbox' ? '[]' : ''}" value="${esc(o)}"${f.type === 'radio' && f.required ? ' required' : ''}> <span>${esc(o)}</span></label>`).join('')}</div>`;
      break;
    case 'hidden':
      return `<input type="hidden" name="${name}" value="${esc(f.default || '')}">`;
    case 'html':
      return `<div class="flx-form__field flx-form__field--html" style="--w:100%">${f.default || ''}</div>`;
    default:
      input = `<input class="flx-form__input" type="${esc(f.type || 'text')}" id="${id}" name="${name}" value="${esc(f.default || '')}"${ph}${req}>`;
  }
  const w = { '100': '100%', '50': '50%', '33': '33.333%', '66': '66.666%', '25': '25%' }[String(f.width || '100')] || '100%';
  return `<div class="flx-form__field flx-form__field--${esc(f.type || 'text')}" style="--w:${w}" data-field="${name}">${label}${input}<div class="flx-form__error" aria-live="polite"></div></div>`;
}

export default [
  {
    type: 'form',
    name: 'Form',
    category: 'Forms',
    icon: 'text-cursor-input',
    keywords: 'contact form builder email lead newsletter',
    defaults: () => ({
      content: {
        formName: 'Contact form',
        fields: [
          { id: uid(), type: 'text', label: 'Name', name: 'name', required: true, width: '50' },
          { id: uid(), type: 'email', label: 'Email', name: 'email', required: true, width: '50' },
          { id: uid(), type: 'text', label: 'Subject', name: 'subject', width: '100' },
          { id: uid(), type: 'textarea', label: 'Message', name: 'message', required: true, width: '100' },
        ],
        submitText: 'Send message',
        successMessage: 'Thanks! We’ll get back to you shortly.',
        errorMessage: 'Please check the highlighted fields.',
        email: true,
        emailTo: '',
        emailSubject: 'New message from {name}',
        store: true,
        honeypot: true,
        buttonVariant: 'primary',
        buttonFull: false,
      },
    }),
    controls: [
      { name: 'formName', label: 'Form name (shown in Form Submissions)', type: 'text' },
      {
        name: 'fields',
        label: 'Fields',
        type: 'repeater',
        titleField: 'label',
        newItem: () => ({ id: uid(), type: 'text', label: 'New field', name: 'field_' + Math.random().toString(36).slice(2, 6), width: '100' }),
        fields: [
          { name: 'type', label: 'Type', type: 'select', options: FIELD_TYPES },
          { name: 'label', label: 'Label', type: 'text' },
          { name: 'name', label: 'Field name (letters, numbers, _)', type: 'text' },
          { name: 'placeholder', label: 'Placeholder', type: 'text', show: (f) => !['radio', 'checkbox', 'hidden', 'html'].includes(f.type) },
          { name: 'options', label: 'Options (one per line)', type: 'textarea', show: (f) => ['select', 'radio', 'checkbox'].includes(f.type) },
          { name: 'default', label: 'Default value / HTML', type: 'text', dynamic: true },
          { name: 'width', label: 'Width', type: 'buttons', options: [{ value: '100', label: '100%' }, { value: '66', label: '⅔' }, { value: '50', label: '½' }, { value: '33', label: '⅓' }, { value: '25', label: '¼' }] },
          { name: 'required', label: 'Required', type: 'toggle', show: (f) => !['hidden', 'html'].includes(f.type) },
        ],
      },
      { type: 'heading', label: 'Submit' },
      { name: 'submitText', label: 'Button text', type: 'text' },
      { name: 'buttonVariant', label: 'Button style', type: 'select', options: [{ value: 'primary', label: 'Primary' }, { value: 'secondary', label: 'Secondary' }, { value: 'outline', label: 'Outline' }] },
      { name: 'buttonFull', label: 'Full-width button', type: 'toggle' },
      { name: 'successMessage', label: 'Success message', type: 'textarea', rows: 2 },
      { name: 'errorMessage', label: 'Error message', type: 'text' },
      { name: 'redirect', label: 'Redirect to URL after submit (optional)', type: 'text' },
      { type: 'heading', label: 'Actions after submit' },
      { name: 'store', label: 'Save in Form Submissions', type: 'toggle' },
      { name: 'email', label: 'Send email notification', type: 'toggle' },
      { name: 'emailTo', label: 'Send to (empty = site admin email)', type: 'text', show: (c) => c.email !== false },
      { name: 'emailSubject', label: 'Email subject ({field_name} placeholders)', type: 'text', show: (c) => c.email !== false },
      { name: 'honeypot', label: 'Spam protection (honeypot)', type: 'toggle' },
    ],
    targets: [
      { key: 'label', label: 'Labels', selector: '.flx-form__label' },
      { key: 'input', label: 'Inputs', selector: '.flx-form__input' },
      { key: 'button', label: 'Button', selector: '.flx-form__submit' },
      { key: 'message', label: 'Messages', selector: '.flx-form__message' },
    ],
    render(n, h) {
      const c = n.content;
      const fields = (c.fields || []).map((f) => fieldHtml(f, 'flxf-' + n.id)).join('');
      const doc = h.doc || {};
      const hidden = `<input type="hidden" name="_flx_kind" value="${esc(doc.kind || 'entry')}"><input type="hidden" name="_flx_source" value="${parseInt(doc.id, 10) || 0}"><input type="hidden" name="_flx_node" value="${n.id}"><input type="hidden" name="_flx_t" value="0">${c.honeypot !== false ? '<div class="flx-form__hp" aria-hidden="true"><input type="text" name="_flx_hp" tabindex="-1" autocomplete="off"></div>' : ''}`;
      const btn = `<div class="flx-form__field flx-form__actions" style="--w:100%"><button type="submit" class="flx-form__submit flx-btn flx-btn--${esc(c.buttonVariant || 'primary')} flx-btn--md${c.buttonFull ? ' flx-btn--block' : ''}">${esc(c.submitText || 'Send')}</button></div>`;
      return h.root('form', '', `<div class="flx-form__fields">${fields}${btn}</div>${hidden}<div class="flx-form__message" role="status" aria-live="polite"></div>`, `method="post" action="${esc(h.opts.formAction || "/flexibuild/form")}" novalidate data-flx-form${h.editor ? ' onsubmit="return false"' : ''}`);
    },
  },
];
