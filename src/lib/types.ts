/**
 * Normalized content shapes the components render.
 *
 * WordPress (WPGraphQL + ACF) data is mapped into these in src/lib/data.ts,
 * and the local fallback content (src/content/fallback.json) is already in
 * this shape, so every component has exactly one input format.
 *
 * Field names match the ACF field names in wp-mu-plugins/tnm-fields.php.
 */

export interface Img {
  src: string;
  alt: string;
  width?: number | null;
  height?: number | null;
}

export interface Link {
  label: string;
  href: string;
}

/** Section backgrounds for the general-purpose blocks (richText, ctaBand). */
export type SectionBackground = 'paper' | 'paper-2' | 'deep' | 'deeper';

export interface HeroCompassBlock {
  type: 'heroCompass';
  title: string;
  subtitle: string;
  taglineLines: string[];
  question: string;
  nameLines: string[];
  cta: Link | null;
}

export interface ProseBlock {
  type: 'prose';
  anchorId: string;
  heading: string;
  lead: string;
  belief: string;
  /** HTML (WYSIWYG): rendered as direct children of .prose */
  body: string;
  frameworkHeading: string;
  strengths: { title: string; body: string }[];
}

export interface ProcessStepsBlock {
  type: 'processSteps';
  anchorId: string;
  heading: string;
  lead: string;
  intro: string;
  steps: { title: string; body: string }[];
}

export interface TeamPartner {
  portrait: Img | null;
  name: string;
  role: string;
  focus: string;
  /** HTML (WYSIWYG): one <p> per bio paragraph */
  bio: string;
}

export interface TeamAdvisor {
  name: string;
  role: string;
  bio: string;
}

export interface TeamBlock {
  type: 'team';
  anchorId: string;
  heading: string;
  /** Founding Partners tier (portrait, focus) */
  partners: TeamPartner[];
  advisors: TeamAdvisor[];
}

export interface StatementBlock {
  type: 'statement';
  anchorId: string;
  heading: string;
  lead: string;
  paragraphs: { text: string; highlight: boolean }[];
}

export interface PerspectivesBlock {
  type: 'perspectives';
  anchorId: string;
  heading: string;
  /** 0 = show all */
  limit: number;
}

export interface ContactBlock {
  type: 'contact';
  anchorId: string;
  heading: string;
  lead: string;
  nameLabel: string;
  emailLabel: string;
  messageLabel: string;
  buttonLabel: string;
  /** Text before the email address, e.g. "Or write to us directly:" */
  emailLine: string;
}

export interface RichTextBlock {
  type: 'richText';
  anchorId: string;
  background: SectionBackground;
  heading: string;
  body: string;
}

export interface CtaBandBlock {
  type: 'ctaBand';
  anchorId: string;
  background: SectionBackground;
  heading: string;
  body: string;
  cta: Link | null;
}

export type Block =
  | HeroCompassBlock
  | ProseBlock
  | ProcessStepsBlock
  | TeamBlock
  | StatementBlock
  | PerspectivesBlock
  | ContactBlock
  | RichTextBlock
  | CtaBandBlock;

export interface NavItem {
  label: string;
  href: string;
  isButton: boolean;
}

export interface SiteSettings {
  brandName: string;
  brandSub: string;
  nav: NavItem[];
  email: string;
  /** LinkedIn company page URL; empty hides the footer link. */
  linkedin: string;
  footerText: string;
  metaTitle: string;
  metaDescription: string;
  ogImage: Img | null;
}

export interface Perspective {
  title: string;
  url: string;
  source: string;
  secondaryLabel: string;
  secondaryUrl: string;
  author: string;
}

export interface Page {
  title: string;
  uri: string;
  metaDescription: string;
  blocks: Block[];
}
