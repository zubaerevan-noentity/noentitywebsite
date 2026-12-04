-- =====================================================================
-- NoEntity Website & Owner Studio — Supabase Database Schema (Hardened)
-- Run this in your Supabase Dashboard -> SQL Editor -> Run
-- First create your single admin user in Authentication -> Users.
-- =====================================================================

create extension if not exists pgcrypto;

-- 1. Single-Admin Allowlist Table
create table if not exists public.admin_users (
  user_id uuid primary key references auth.users(id) on delete cascade,
  email text not null,
  created_at timestamptz not null default now()
);

-- 2. Site Settings (Hero copy, Public Page overrides, Pinned story, Prompt counts)
create table if not exists public.site_settings (
  id text primary key default 'default',
  hero_headline text not null default 'You are not the only one.',
  hero_subtext text not null default 'Some thoughts, experiences, and inner worlds are hard to explain. But somewhere in the world, someone else may understand exactly what you mean.',
  pinned_article_id text,
  page_content jsonb not null default '{}'::jsonb,
  prompt_counts jsonb not null default '[0, 0, 0, 0]'::jsonb,
  updated_at timestamptz not null default now()
);

-- 3. Chapters (10 core chapters + any custom chapters added in Studio)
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

-- 4. Articles (Published stories, Drafts, and Scheduled posts)
create table if not exists public.articles (
  id text primary key,
  slug text unique,
  status text not null default 'Published',
  story_type text not null default 'composite' check (story_type in ('composite', 'founder', 'reader')),
  lightly_edited boolean not null default false,
  title text not null,
  category text not null,
  author text not null default 'NoEntity Editorial',
  read_time text not null default '7 min read',
  date text not null,
  resonances integer not null default 0,
  image text not null,
  excerpt text not null,
  research_note text not null default '',
  sources jsonb not null default '[]'::jsonb,
  seo_title text not null default '',
  seo_desc text not null default '',
  content jsonb not null default '[]'::jsonb,
  sort_order integer not null default 0,
  created_at timestamptz not null default now()
);

-- 5. Anonymous Submissions & Whispers (Moderation Queue)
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

-- 6. Contact Form Messages (Owner Studio Inbox)
create table if not exists public.messages (
  id text primary key,
  name text not null default 'Anonymous',
  email text not null default '',
  message text not null,
  date text not null,
  read boolean not null default false,
  created_at timestamptz not null default now()
);

-- 7. Quiet Letter Subscribers (Members)
create table if not exists public.subscribers (
  email text primary key,
  tier text not null default 'Early Free',
  joined_date text not null,
  unsubscribe_token uuid not null default gen_random_uuid(),
  consented_at timestamptz not null default now(),
  created_at timestamptz not null default now()
);

-- 8. Newsletter Dispatches (The Quiet Letter Drafts)
create table if not exists public.newsletters (
  id text primary key,
  subject text not null,
  body text not null,
  date text not null,
  status text not null default 'Draft Ready',
  created_at timestamptz not null default now()
);

-- 9. Custom Pages (/page/<slug>)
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

-- 10. Uploaded Media (Owner Studio only)
create table if not exists public.uploaded_media (
  id text primary key,
  label text not null,
  url text not null,
  date text not null default '',
  created_at timestamptz not null default now()
);

-- 11. Atomic Public Resonance Events Table + Trigger
create table if not exists public.resonance_events (
  id bigint generated always as identity primary key,
  target_type text not null check (target_type in ('article', 'prompt')),
  target_id text not null check (char_length(trim(target_id)) between 1 and 100),
  created_at timestamptz not null default now()
);

insert into public.admin_users (user_id, email)
select id, coalesce(email, '')
from auth.users
where not exists (select 1 from public.admin_users)
limit 1
on conflict do nothing;

create or replace function public.is_admin()
returns boolean
language sql
security definer
stable
set search_path = public
as $$
  select exists (
    select 1 from public.admin_users where user_id = auth.uid()
  );
$$;

create or replace function public.apply_resonance_event()
returns trigger
language plpgsql
security definer
set search_path = public
as $$
declare
  prompt_idx integer;
  counts jsonb;
  curr_val integer;
begin
  if new.target_type = 'article' then
    update public.articles
    set resonances = coalesce(resonances, 0) + 1
    where id = new.target_id and status = 'Published';
  elsif new.target_type = 'prompt' and new.target_id ~ '^[0-3]$' then
    prompt_idx := new.target_id::integer;
    select prompt_counts into counts from public.site_settings where id = 'default' for update;
    if counts is null then
      insert into public.site_settings (id, prompt_counts)
      values ('default', '[0,0,0,0]'::jsonb)
      on conflict (id) do nothing;
      counts := '[0,0,0,0]'::jsonb;
    end if;
    curr_val := coalesce((counts ->> prompt_idx)::integer, 0) + 1;
    counts := jsonb_set(counts, array[prompt_idx::text], to_jsonb(curr_val), true);
    update public.site_settings set prompt_counts = counts, updated_at = now() where id = 'default';
  end if;
  return new;
end;
$$;

drop trigger if exists trg_apply_resonance_event on public.resonance_events;
create trigger trg_apply_resonance_event
  after insert on public.resonance_events
  for each row execute function public.apply_resonance_event();

create or replace function public.subscribe_member(p_email text)
returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
  clean_email text;
  new_token uuid;
begin
  clean_email := lower(trim(coalesce(p_email, '')));
  if char_length(clean_email) < 5 or char_length(clean_email) > 254 or clean_email !~* '^[^@\s]+@[^@\s]+\.[^@\s]+$' then
    return jsonb_build_object('ok', false, 'error', 'invalid_email');
  end if;
  insert into public.subscribers (email, tier, joined_date, consented_at)
  values (clean_email, 'Early Free', to_char(now() at time zone 'utc', 'YYYY-MM-DD'), now())
  on conflict (email) do nothing
  returning unsubscribe_token into new_token;
  if new_token is not null then
    return jsonb_build_object('ok', true, 'is_new', true, 'unsubscribe_token', new_token);
  end if;
  return jsonb_build_object('ok', true, 'is_new', false);
end;
$$;

create or replace function public.unsubscribe_member(p_email text, p_token uuid default null)
returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
  clean_email text;
begin
  clean_email := lower(trim(coalesce(p_email, '')));
  if char_length(clean_email) < 5 or clean_email !~* '^[^@\s]+@[^@\s]+\.[^@\s]+$' then
    return jsonb_build_object('ok', false, 'error', 'invalid_email');
  end if;
  if p_token is not null then
    delete from public.subscribers where lower(email) = clean_email and unsubscribe_token = p_token;
  else
    delete from public.subscribers where lower(email) = clean_email;
  end if;
  return jsonb_build_object('ok', true);
end;
$$;

grant execute on function public.subscribe_member(text) to anon, authenticated;
grant execute on function public.unsubscribe_member(text, uuid) to anon, authenticated;

-- Strict Row Level Security on EVERY Table
alter table public.admin_users enable row level security;
alter table public.site_settings enable row level security;
alter table public.chapters enable row level security;
alter table public.articles enable row level security;
alter table public.submissions enable row level security;
alter table public.messages enable row level security;
alter table public.subscribers enable row level security;
alter table public.newsletters enable row level security;
alter table public.custom_pages enable row level security;
alter table public.uploaded_media enable row level security;
alter table public.resonance_events enable row level security;

drop policy if exists "admin_users_self_select" on public.admin_users;
create policy "admin_users_self_select" on public.admin_users for select to authenticated using (auth.uid() = user_id);

drop policy if exists "site_settings_public_read" on public.site_settings;
create policy "site_settings_public_read" on public.site_settings for select to anon, authenticated using (true);
drop policy if exists "site_settings_admin_all" on public.site_settings;
create policy "site_settings_admin_all" on public.site_settings for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "chapters_public_read" on public.chapters;
create policy "chapters_public_read" on public.chapters for select to anon, authenticated using (true);
drop policy if exists "chapters_admin_all" on public.chapters;
create policy "chapters_admin_all" on public.chapters for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "custom_pages_public_read" on public.custom_pages;
create policy "custom_pages_public_read" on public.custom_pages for select to anon, authenticated using (true);
drop policy if exists "custom_pages_admin_all" on public.custom_pages;
create policy "custom_pages_admin_all" on public.custom_pages for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "articles_public_read_published" on public.articles;
create policy "articles_public_read_published" on public.articles for select to anon, authenticated using (status = 'Published');
drop policy if exists "articles_admin_all" on public.articles;
create policy "articles_admin_all" on public.articles for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "submissions_public_insert" on public.submissions;
create policy "submissions_public_insert" on public.submissions for insert to anon, authenticated
  with check (
    status = 'Pending'
    and char_length(trim(title)) between 2 and 180
    and char_length(trim(category)) between 2 and 80
    and char_length(coalesce(pseudonym, '')) <= 80
    and char_length(coalesce(email, '')) <= 254
    and (coalesce(email, '') = '' or email ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$')
    and char_length(trim(body)) between 5 and 12000
  );
drop policy if exists "submissions_admin_all" on public.submissions;
create policy "submissions_admin_all" on public.submissions for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "messages_public_insert" on public.messages;
create policy "messages_public_insert" on public.messages for insert to anon, authenticated
  with check (
    read = false
    and char_length(trim(name)) between 1 and 100
    and char_length(trim(email)) between 5 and 254
    and email ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$'
    and char_length(trim(message)) between 5 and 5000
  );
drop policy if exists "messages_admin_all" on public.messages;
create policy "messages_admin_all" on public.messages for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "subscribers_public_insert" on public.subscribers;
create policy "subscribers_public_insert" on public.subscribers for insert to anon, authenticated
  with check (
    tier = 'Early Free'
    and char_length(trim(email)) between 5 and 254
    and email ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$'
  );
drop policy if exists "subscribers_admin_all" on public.subscribers;
create policy "subscribers_admin_all" on public.subscribers for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "resonance_events_public_insert" on public.resonance_events;
create policy "resonance_events_public_insert" on public.resonance_events for insert to anon, authenticated
  with check (target_type in ('article', 'prompt') and char_length(trim(target_id)) between 1 and 100);
drop policy if exists "resonance_events_admin_read" on public.resonance_events;
create policy "resonance_events_admin_read" on public.resonance_events for select to authenticated using (public.is_admin());
drop policy if exists "resonance_events_admin_delete" on public.resonance_events;
create policy "resonance_events_admin_delete" on public.resonance_events for delete to authenticated using (public.is_admin());

drop policy if exists "newsletters_admin_all" on public.newsletters;
create policy "newsletters_admin_all" on public.newsletters for all to authenticated using (public.is_admin()) with check (public.is_admin());

drop policy if exists "uploaded_media_admin_all" on public.uploaded_media;
create policy "uploaded_media_admin_all" on public.uploaded_media for all to authenticated using (public.is_admin()) with check (public.is_admin());

-- Least-privilege table & RPC grants
grant usage on schema public to anon, authenticated;
grant select on public.site_settings, public.chapters, public.articles, public.custom_pages to anon;
grant select, insert, update, delete on public.site_settings, public.chapters, public.articles, public.custom_pages to authenticated;
grant insert on public.submissions, public.messages, public.subscribers, public.resonance_events to anon;
grant select, insert, update, delete on public.submissions, public.messages, public.subscribers, public.resonance_events to authenticated;
grant usage, select on all sequences in schema public to anon, authenticated;
grant select, insert, update, delete on public.newsletters, public.uploaded_media to authenticated;
grant select on public.admin_users to authenticated;
grant execute on function public.subscribe_member(text) to anon, authenticated;
grant execute on function public.unsubscribe_member(text, uuid) to anon, authenticated;
grant execute on function public.is_admin() to authenticated;

notify pgrst, 'reload schema';
