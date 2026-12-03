-- =====================================================================
-- NoEntity Website & Owner Studio — Supabase Database Schema
-- Run this entire script in your Supabase Dashboard → SQL Editor → Run
-- =====================================================================

-- 1. Site Settings (Hero copy, Public Page overrides, Pinned story, Prompts, Studio settings)
create table if not exists public.site_settings (
  id text primary key default 'default',
  hero_headline text not null default 'You are not the only one.',
  hero_subtext text not null default 'Some thoughts, experiences, and inner worlds are hard to explain. But somewhere in the world, someone else may understand exactly what you mean.',
  pinned_article_id text,
  secret_hash text not null default 'studio',
  admin_password text not null default 'noentity',
  page_content jsonb not null default '{}'::jsonb,
  prompt_counts jsonb not null default '[412, 538, 389, 624]'::jsonb,
  updated_at timestamptz not null default now()
);

-- 2. Chapters (10 core chapters + any custom chapters added in Studio)
create table if not exists public.chapters (
  id text primary key,
  sort_order integer not null default 0,
  num text not null,
  name text not null,
  mood text not null,
  short text not null,
  research text not null default '',
  cover text not null,
  object_pos text not null default 'object-center',
  updated_at timestamptz not null default now()
);

-- 3. Articles (Published stories, Drafts, and Scheduled posts)
create table if not exists public.articles (
  id text primary key,
  status text not null default 'Published',
  title text not null,
  category text not null,
  author text not null default 'Editorial Desk',
  read_time text not null default '7 min read',
  date text not null,
  resonances integer not null default 0,
  image text not null,
  excerpt text not null,
  research_note text not null default '',
  seo_title text not null default '',
  seo_desc text not null default '',
  content jsonb not null default '[]'::jsonb,
  sort_order integer not null default 0,
  created_at timestamptz not null default now()
);

-- 4. Anonymous Submissions & Whispers (Moderation Queue)
create table if not exists public.submissions (
  id text primary key,
  title text not null,
  category text not null,
  pseudonym text not null default 'Anonymous',
  email text not null default '',
  body text not null,
  date text not null,
  status text not null default 'Pending',
  created_at timestamptz not null default now()
);

-- 5. Contact Form Messages (Owner Studio Inbox)
create table if not exists public.messages (
  id text primary key,
  name text not null default 'Anonymous',
  email text not null default '',
  message text not null,
  date text not null,
  read boolean not null default false,
  created_at timestamptz not null default now()
);

-- 6. Quiet Letter Subscribers (Members)
create table if not exists public.subscribers (
  email text primary key,
  tier text not null default 'Early Free',
  joined_date text not null,
  created_at timestamptz not null default now()
);

-- 7. Newsletter Dispatches (The Quiet Letter Drafts)
create table if not exists public.newsletters (
  id text primary key,
  subject text not null,
  body text not null,
  date text not null,
  status text not null default 'Draft Ready',
  created_at timestamptz not null default now()
);

-- 8. Custom Pages (#page/<slug>)
create table if not exists public.custom_pages (
  id text primary key,
  title text not null,
  slug text unique not null,
  eyebrow text not null default '',
  body text not null default '',
  show_in_nav boolean not null default true,
  updated_at text not null default '',
  created_at timestamptz not null default now()
);

-- 9. Uploaded Media (Data URLs now, ready for Supabase Storage URLs later)
create table if not exists public.uploaded_media (
  id text primary key,
  label text not null,
  url text not null,
  date text not null default '',
  created_at timestamptz not null default now()
);

-- =====================================================================
-- Row Level Security (RLS) Policies
-- Enables live persistence from the browser using your Publishable Key.
-- NOTE: When you split Owner Studio onto studio.noentity.com with
-- Supabase Auth, restrict admin write/read policies to auth.role() = 'authenticated'.
-- =====================================================================
alter table public.site_settings enable row level security;
alter table public.chapters enable row level security;
alter table public.articles enable row level security;
alter table public.submissions enable row level security;
alter table public.messages enable row level security;
alter table public.subscribers enable row level security;
alter table public.newsletters enable row level security;
alter table public.custom_pages enable row level security;
alter table public.uploaded_media enable row level security;

drop policy if exists "noentity_all_site_settings" on public.site_settings;
create policy "noentity_all_site_settings" on public.site_settings for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_chapters" on public.chapters;
create policy "noentity_all_chapters" on public.chapters for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_articles" on public.articles;
create policy "noentity_all_articles" on public.articles for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_submissions" on public.submissions;
create policy "noentity_all_submissions" on public.submissions for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_messages" on public.messages;
create policy "noentity_all_messages" on public.messages for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_subscribers" on public.subscribers;
create policy "noentity_all_subscribers" on public.subscribers for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_newsletters" on public.newsletters;
create policy "noentity_all_newsletters" on public.newsletters for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_custom_pages" on public.custom_pages;
create policy "noentity_all_custom_pages" on public.custom_pages for all to anon, authenticated using (true) with check (true);

drop policy if exists "noentity_all_uploaded_media" on public.uploaded_media;
create policy "noentity_all_uploaded_media" on public.uploaded_media for all to anon, authenticated using (true) with check (true);
