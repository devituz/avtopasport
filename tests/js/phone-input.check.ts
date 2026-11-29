// Telefon maydoni (PhoneInput) mantig'i: tahrir, ustidan yozish, paste, "99 8xx" raqamlar.
// Ishga tushirish: node --experimental-strip-types tests/js/phone-input.check.ts
import { applyPhoneInput, formatPhoneLocal, phoneLocalDigits } from '../../resources/js/lib/phone.ts';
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
console.log(fail ? `\n${fail} ta YIQILDI` : '\nHAMMASI O\'TDI');
process.exit(fail ? 1 : 0);
