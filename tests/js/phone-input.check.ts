// Telefon maydoni (PhoneInput) mantig'i: tahrir, ustidan yozish, paste, "99 8xx" raqamlar.
// Ishga tushirish: node --experimental-strip-types tests/js/phone-input.check.ts
import { applyPhoneEdit, applyPhoneInput, formatPhoneLocal, phoneLocalDigits, phoneToE164, phoneValueLocalDigits } from '../../resources/js/lib/phone.ts';
let fail = 0;
const eq = (name: string, got: unknown, want: unknown) => { const ok = JSON.stringify(got) === JSON.stringify(want); if (!ok) fail++; console.log(ok ? 'OK  ' : 'FAIL', name, ok ? '' : `got=${JSON.stringify(got)} want=${JSON.stringify(want)}`); };
// field state: formatted string + caret; type a char at caret
function type(f: string, caret: number, ch: string) { const raw = f.slice(0, caret) + ch + f.slice(caret); const r = applyPhoneInput(raw, caret + 1); return r; }
function bksp(f: string, caret: number) { const raw = f.slice(0, caret - 1) + f.slice(caret); return applyPhoneInput(raw, caret - 1); }
const full = '99 899 89 98';
eq('video: 99 8.. raqamda o\'rtaga yozish 998 ni kesmaydi', type(full, 4, '2').digits, '998298998'.slice(0,9) === '998298998' ? '998298998' : '');
eq('overtype: 2-raqam o\'rniga', type(full, 1, '2').digits, '928998998');
eq('overtype formatted', type(full, 1, '2').formatted, '92 899 89 98');
eq('overtype caret keyingi raqamga', type(full, 1, '2').caret, 2);
eq('backspace o\'rtada', bksp(full, 4).digits, '99998998');
eq('bo\'sh maydonga ketma-ket 900000030', '900000030'.split('').reduce((f, c) => type(f, f.length, c).formatted, ''), '90 000 00 30');
eq('qo\'lda 998900000030 yozish', '998900000030'.split('').reduce((f, c) => type(f, f.length, c).formatted, ''), '90 000 00 30');
eq('qo\'lda 998998998998 (Beeline) yozish', '998998998998'.split('').reduce((f, c) => type(f, f.length, c).formatted, ''), '99 899 89 98');
eq('paste +998 90 000 00 30', applyPhoneInput('+998 90 000 00 30', 17).formatted, '90 000 00 30');
eq('paste +998998998998', applyPhoneInput('+998998998998', 13).formatted, '99 899 89 98');
eq('paste 998998998 (9 raqam, mahalliy)', applyPhoneInput('998998998', 9).formatted, '99 899 89 98');
eq('value prop +998998998998', formatPhoneLocal(phoneLocalDigits('+998998998998')), '99 899 89 98');
eq('value prop +998900000030', formatPhoneLocal(phoneLocalDigits('+998900000030')), '90 000 00 30');
eq('ikki marta prefiks', phoneLocalDigits('+998 +998 90 000 00 30'), '900000030');
eq('select-all va yangi raqam', applyPhoneInput('9', 1).formatted, '9');
// videodagi ketma-ketlik: 99 899 89 98 -> 92 929 29 22 ga tuzatish (har raqamni ustidan yozish)
let f = full; const target = '929292922';
for (let i = 0, pos = 0; i < 9; i++) { while (!/\d/.test(f[pos])) pos++; if (f[pos] !== target[i]) { const r = type(f, pos, target[i]); f = r.formatted; pos = r.caret; } else pos++; }
eq('videodagi tuzatish natijasi', f, '92 929 29 22');
// --- To'liq aylanish: maydon -> onChange("+998…") -> value prop -> maydon (komponent aynan shunday ishlaydi).
// 20b7012 dan keyin chala raqam "+9989" -> "99 89" bo'lib qaytardi: birinchi raqamdanoq tahrir buzilardi.
type St = { value: string; caret: number };
const shown = (v: string) => formatPhoneLocal(phoneValueLocalDigits(v));
function edit(st: St, raw: string, caret: number, inputType?: string): St {
    const r = applyPhoneEdit(raw, caret, phoneValueLocalDigits(st.value), inputType);
    return { value: phoneToE164(r.digits), caret: r.caret };
}
const tKey = (st: St, ch: string): St => { const f = shown(st.value); return edit(st, f.slice(0, st.caret) + ch + f.slice(st.caret), st.caret + 1, 'insertText'); };
const tBk = (st: St): St => { const f = shown(st.value); return edit(st, f.slice(0, st.caret - 1) + f.slice(st.caret), st.caret - 1, 'deleteContentBackward'); };
const tDel = (st: St): St => { const f = shown(st.value); return edit(st, f.slice(0, st.caret) + f.slice(st.caret + 1), st.caret, 'deleteContentForward'); };
const typeAll = (s: string) => s.split('').reduce((st, c) => tKey(st, c), { value: '', caret: 0 } as St);
eq('aylanish: "9" yozilsa "9"', shown(typeAll('9').value), '9');
eq('aylanish: "90" -> "90"', shown(typeAll('90').value), '90');
eq('aylanish: 901234567', shown(typeAll('901234567').value), '90 123 45 67');
eq('aylanish: 998998998 (Beeline) qo\'lda', shown(typeAll('998998998').value), '99 899 89 98');
eq('aylanish: 998901234567 qo\'lda', shown(typeAll('998901234567').value), '90 123 45 67');
let st = typeAll('901234567');
st = { ...st, caret: 8 }; // "90 123 4|5 67"
st = tBk(st); eq('o\'rtada backspace', [shown(st.value), st.caret], ['90 123 56 7', 6]);
st = tBk(st); eq('yana backspace', [shown(st.value), st.caret], ['90 125 67', 5]);
st = { ...st, caret: 3 }; // "90 |125 67"
st = tBk(st); eq('bo\'sh joydan keyin backspace oldingi raqamni o\'chiradi', [shown(st.value), st.caret], ['91 256 7', 1]);
st = tKey(st, '0'); eq('o\'rtaga raqam qo\'shish', [shown(st.value), st.caret], ['90 125 67', 2]);
st = tDel(st); eq('bo\'sh joy oldida Delete keyingi raqamni o\'chiradi', [shown(st.value), st.caret], ['90 256 7', 2]);
eq('value prop chala +9989', phoneValueLocalDigits('+9989'), '9');
eq('value prop chala +99899812 (Beeline)', phoneValueLocalDigits('+99899812'), '99812');
eq('value prop to\'liq +998998998998', phoneValueLocalDigits('+998998998998'), '998998998');
eq('value prop mahalliy 901234567', phoneValueLocalDigits('901234567'), '901234567');
eq('value prop bo\'sh', phoneValueLocalDigits(''), '');
eq('paste "90 123 45 67" bo\'sh maydonga', shown(edit({ value: '', caret: 0 }, '90 123 45 67', 12, 'insertFromPaste').value), '90 123 45 67');
eq('paste "+998901234567" bo\'sh maydonga', shown(edit({ value: '', caret: 0 }, '+998901234567', 13, 'insertFromPaste').value), '90 123 45 67');
console.log(fail ? `\n${fail} ta YIQILDI` : '\nHAMMASI O\'TDI');
process.exit(fail ? 1 : 0);
