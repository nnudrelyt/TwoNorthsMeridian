import type { SectionBackground } from './types';

/** Section background → class (styles at the end of src/styles/global.css). */
export function bgClass(bg: SectionBackground | null | undefined): string {
  switch (bg) {
    case 'paper-2': return 'bg-alt';
    case 'deep': return 'bg-deep';
    case 'deeper': return 'bg-deeper';
    default: return '';
  }
}
