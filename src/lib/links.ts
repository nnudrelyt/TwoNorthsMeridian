/**
 * Nav and button links are typed into WordPress as "#contact" (a section on
 * the home page) or "/some-page/". Off the home page, "#contact" has to
 * point back to the home page's section.
 */
export function navHref(href: string, isHome: boolean): string {
  if (href.startsWith('#') && !isHome) return '/' + href;
  return href;
}

/** True for links that leave the site (opened in a new tab). */
export function isExternal(href: string): boolean {
  return /^https?:\/\//i.test(href);
}
