import tsParser from '@typescript-eslint/parser';
import vueParser from 'vue-eslint-parser';

// Native alert()/confirm()/prompt() are replaced by the branded dialog helper (window.adtDialog).
export default [
  { ignores: ['dist/**', 'static/js/lib/**', '**/*.min.js', 'src/**/*.d.ts'] },
  { files: ['src/**/*.ts'], languageOptions: { parser: tsParser }, rules: { 'no-alert': 'error' } },
  {
    files: ['src/**/*.vue'],
    languageOptions: { parser: vueParser, parserOptions: { parser: tsParser } },
    rules: { 'no-alert': 'error' },
  },
  { files: ['static/js/**/*.js'], rules: { 'no-alert': 'error' } },
];
