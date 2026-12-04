create extension if not exists pgcrypto;

alter table public.articles
  add column if not exists story_type text not null default 'composite';

alter table public.articles
  drop constraint if exists articles_story_type_check;

alter table public.articles
  add constraint articles_story_type_check
  check (story_type in ('composite', 'founder', 'reader'));

update public.articles
set story_type = 'composite',
    author = 'NoEntity Editorial'
where id like 'story-%'
  and (
    author in ('A Quiet Reader', 'Editorial Desk', 'Anonymous Contributor', 'NoEntity Editorial')
    or author is null
    or trim(author) = ''
  );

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
