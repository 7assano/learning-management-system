const COLORS = {
  primary: 'bg-blue-700 text-white hover:bg-blue-800',
  secondary:
    'border border-slate-400 bg-white text-slate-900 hover:bg-slate-100',
  danger: 'bg-red-700 text-white hover:bg-red-800',
};

export type ButtonVariant = keyof typeof COLORS;

/** For everything that looks like a button. */
export function buttonClass(variant: ButtonVariant): string {
  return `rounded-lg px-4 py-2 font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700 ${COLORS[variant]}`;
}
