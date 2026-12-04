/* =====================================================================
   NoEntity Shared Editorial Data & Safe Rendering Helpers
   Loaded by both public site (/index.html) and Owner Studio (/studio/)
===================================================================== */
(function (global) {
  'use strict';

  function escapeHTML(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function escapeAttr(str) {
    return escapeHTML(str).replace(/`/g, '&#96;');
  }

  function slugify(str) {
    return String(str == null ? '' : str)
      .toLowerCase()
      .replace(/['’]/g, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 80);
  }

  function normalizeStoryType(val) {
    const v = String(val == null ? '' : val).trim().toLowerCase();
    if (v === 'founder' || v === 'reader') return v;
    return 'composite';
  }

  function resolveAssetUrl(url) {
    const raw = String(url == null ? '' : url).trim();
    if (!raw) return resolveAssetUrl('images/photo-rain.jpg');
    if (/^(data:image\/(png|jpe?g|webp|gif);base64,|https?:\/\/)/i.test(raw)) {
      return raw;
    }
    if (raw.startsWith('/images/')) {
      return (typeof window !== 'undefined' && window.location && window.location.protocol === 'file:')
        ? raw.slice(1)
        : raw;
    }
    if (raw.startsWith('images/')) {
      return (typeof window !== 'undefined' && window.location && window.location.protocol === 'file:')
        ? raw
        : '/' + raw;
    }
    return resolveAssetUrl('images/photo-rain.jpg');
  }

  function sanitizeExternalUrl(url) {
    const raw = String(url == null ? '' : url).trim();
    try {
      const parsed = new URL(raw);
      if (parsed.protocol === 'https:' || parsed.protocol === 'http:') {
        return parsed.href;
      }
    } catch {}
    return '';
  }

  const COVER_PRESETS = [
    { label: 'Rain Window', url: 'images/photo-rain.jpg', fallback: 'https://images.unsplash.com/photo-1515694346937-94d85e41e6f0?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Grass & Sky', url: 'images/photo-grass.jpg', fallback: 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Rainy City', url: 'images/photo-raincity.jpg', fallback: 'https://images.unsplash.com/photo-1519681393784-d120267933ba?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Quiet Bench', url: 'images/photo-bench.jpg', fallback: 'https://images.unsplash.com/photo-1470252649378-9c29740c9fa8?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Empty Chair', url: 'images/photo-chair.jpg', fallback: 'https://images.unsplash.com/photo-1507652313519-d4e9174996dd?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Long Corridor', url: 'images/photo-corridor.jpg', fallback: 'https://images.unsplash.com/photo-1505691938895-1758d7feb511?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Quiet Desk', url: 'images/photo-desk.jpg', fallback: 'https://images.unsplash.com/photo-1455390582262-044cdead277a?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Open Diary', url: 'images/photo-diary.jpg', fallback: 'https://images.unsplash.com/photo-1517842645767-c639042777db?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Half-Open Door', url: 'images/photo-door.jpg', fallback: 'https://images.unsplash.com/photo-1449247709967-d4461a6a6103?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Misty Forest', url: 'images/photo-forest.jpg', fallback: 'https://images.unsplash.com/photo-1448375240586-882707db888b?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Twilight Hero', url: 'images/photo-hero.jpg', fallback: 'https://images.unsplash.com/photo-1475274047050-1d0c0975c63e?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Quiet Kitchen', url: 'images/photo-kitchen.jpg', fallback: 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Night Lamp', url: 'images/photo-lamp.jpg', fallback: 'https://images.unsplash.com/photo-1513506003901-1e6a229e2d15?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Foggy Streetlamp', url: 'images/photo-lampfog.jpg', fallback: 'https://images.unsplash.com/photo-1485236715568-ddc5ee6ca227?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Still Library', url: 'images/photo-library.jpg', fallback: 'https://images.unsplash.com/photo-1507842217343-583bb7270b66?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Lone Silhouette', url: 'images/photo-lone.jpg', fallback: 'https://images.unsplash.com/photo-1499209974431-9dddcece7f88?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Notebook', url: 'images/photo-notebook.jpg', fallback: 'https://images.unsplash.com/photo-1471107340929-a87cd0f5b5f3?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Dark Ocean', url: 'images/photo-ocean.jpg', fallback: 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Distant Shore', url: 'images/photo-shore.jpg', fallback: 'https://images.unsplash.com/photo-1505118380757-91f5f5632de0?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Quiet Stairs', url: 'images/photo-stairs.jpg', fallback: 'https://images.unsplash.com/photo-1494526585095-c41746248156?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Shadow Stripes', url: 'images/photo-stripes.jpg', fallback: 'https://images.unsplash.com/photo-1509198397868-475647b2a1e5?auto=format&fit=crop&w=1200&q=80' },
    { label: 'Night Train', url: 'images/photo-train.jpg', fallback: 'https://images.unsplash.com/photo-1474487548417-781cb71495f3?auto=format&fit=crop&w=1200&q=80' }
  ];

  function getFallbackImg(url) {
    const normalized = String(url || '').replace(/^\//, '');
    const preset = COVER_PRESETS.find(c => c.url === normalized || c.url === url);
    return preset ? preset.fallback : 'https://images.unsplash.com/photo-1475274047050-1d0c0975c63e?auto=format&fit=crop&w=1200&q=80';
  }

  function handleImgFallback(img) {
    if (!img || img.dataset.triedFallback) return;
    img.dataset.triedFallback = '1';
    img.src = img.dataset.fallback || getFallbackImg(img.getAttribute('src'));
  }

  const EXPERIENCES = [
    { num: '01', name: 'Overthinking', mood: 'Restless & Replaying', short: 'Replaying conversations, analyzing every pause, and minds that refuse to power down.', cover: 'images/photo-rain.jpg', objectPos: 'object-center', research: 'Informed by Dr. Susan Nolen-Hoeksema’s research on rumination.' },
    { num: '02', name: 'Maladaptive Daydreaming', mood: 'Lost in Inner Worlds', short: 'Vivid, cinematic inner worlds triggered by music or pacing that feel as real as daily life.', cover: 'images/photo-grass.jpg', objectPos: 'object-bottom', research: 'Informed by Prof. Eli Somer’s foundational studies on Maladaptive Daydreaming.' },
    { num: '03', name: 'Feeling Watched', mood: 'Self-Conscious Outside', short: 'Stepping into public spaces and feeling an invisible spotlight tracking every small movement.', cover: 'images/photo-raincity.jpg', objectPos: 'object-center', research: 'Informed by Prof. Thomas Gilovich’s work on The Spotlight Effect.' },
    { num: '04', name: 'Feeling Detached', mood: 'Behind Glass / Numb', short: 'Moments when the world feels slightly muffled, like watching your own life from a seat behind glass.', cover: 'images/photo-corridor.jpg', objectPos: 'object-center', research: 'Informed by psychological studies on transient emotional numbing and detachment.' },
    { num: '05', name: 'Uninvited Thoughts', mood: 'Startled by My Own Mind', short: 'Sudden, strange, or uncomfortable thoughts that flash across a quiet mind unasked.', cover: 'images/photo-lampfog.jpg', objectPos: 'object-center', research: 'Informed by cognitive research showing over 90% of people experience intrusive thoughts.' },
    { num: '06', name: 'Unspoken Feelings', mood: 'Hard to Name', short: 'Heavy, nuanced emotions you carry for months without ever finding the right sentence for them.', cover: 'images/photo-diary.jpg', objectPos: 'object-center', research: 'Informed by Dr. Lisa Feldman Barrett’s research on emotional granularity.' },
    { num: '07', name: 'Feeling Different', mood: 'Quietly Misunderstood', short: 'Standing in a crowded room and sensing an invisible glass pane between you and everyone else.', cover: 'images/photo-lone.jpg', objectPos: 'object-center', research: 'Informed by social belonging and perceived-difference studies.' },
    { num: '08', name: 'Quiet Minds', mood: 'Calm Outside, Full Inside', short: 'Minds that look completely still from the outside while holding rich, layered inner depth.', cover: 'images/photo-library.jpg', objectPos: 'object-center', research: 'Informed by Dr. Elaine Aron’s work on sensory processing sensitivity.' },
    { num: '09', name: '3 a.m. Minds', mood: 'Heavy After Midnight', short: 'Why small daytime worries double in volume the moment the house goes dark and silent.', cover: 'images/photo-lamp.jpg', objectPos: 'object-center', research: 'Informed by Dr. Elizabeth Klerman’s “Mind After Midnight” circadian hypothesis.' },
    { num: '10', name: 'Invisible Weight', mood: 'Tired of Saying “I’m Fine”', short: 'The quiet exhaustion of holding everything together smoothly for everyone around you.', cover: 'images/photo-bench.jpg', objectPos: 'object-center', research: 'Informed by Dr. Arlie Hochschild’s research on emotional labor and masking.' }
  ];

  const EXTRA_IMAGES = [
    'https://images.unsplash.com/photo-1518837695005-2083093ee35b?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1465146344425-f00d5f5c8f07?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1501785888041-af3ef285b470?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1470071459604-3b5ec3a7fe05?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1469474968028-56623f02e42e?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1506744038136-46273834b3fb?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1433086966358-54859d0ed716?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1472214103451-9374bd1c798e?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1511497584788-876760111969?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1502082553048-f009c37129b9?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1490730141103-6cac27aaab94?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1508739773434-c26b3d09e071?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1476514525535-07fb3b4ae5f1?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1493246507139-91e8fad9978e?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1519681393784-d120267933ba?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1510784722466-f2aa9c52fff6?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1505765050516-f72dcac9c60e?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1439853949127-fa647821eba0?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1426604966848-d7adac402bff?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1465056836041-7f43ac27dcb5?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1444703686981-a3abbc4d4fe3?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1419242902214-272b3f66ee7a?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1451187580459-43490279c0fa?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1477959858617-67f85cf4f1df?auto=format&fit=crop&w=1200&q=80',
    'https://images.unsplash.com/photo-1514565131-fce0801e5785?auto=format&fit=crop&w=1200&q=80'
  ];

  const STORY_SEEDS = [
    // 01. Overthinking
    { cat: 'Overthinking', title: 'The Conversations That Only Happen in Your Mind', img: 'images/photo-rain.jpg', excerpt: 'Why a three-minute hallway exchange can still be replaying in high definition long after the lights go out.' },
    { cat: 'Overthinking', title: 'The Exhaustion of Thinking About Everything', img: 'images/photo-desk.jpg', excerpt: 'When your body has barely moved all afternoon, yet your mind feels like it has run a marathon.' },
    { cat: 'Overthinking', title: 'Reading Between Lines That Were Never Written', img: EXTRA_IMAGES[0], excerpt: 'How a single delayed reply or a brief “okay” can quietly rewrite an entire evening.' },
    { cat: 'Overthinking', title: 'Rehearsing Apologies for Mistakes You Haven’t Made', img: EXTRA_IMAGES[1], excerpt: 'Preparing defensive speeches in the shower for arguments that may never happen.' },
    { cat: 'Overthinking', title: 'When “Just Stop Thinking About It” Makes It Louder', img: EXTRA_IMAGES[2], excerpt: 'Why trying to force a racing mind into silence only gives it another problem to solve.' },

    // 02. Maladaptive Daydreaming
    { cat: 'Maladaptive Daydreaming', title: 'When Your Imagination Feels More Real Than Reality', img: 'images/photo-grass.jpg', excerpt: 'On headphones, long pacing routes, and entire parallel lives built quietly behind closed doors.' },
    { cat: 'Maladaptive Daydreaming', title: 'The Soundtrack That Opens Another World', img: 'images/photo-train.jpg', excerpt: 'How one familiar chorus can pull you out of a grey Tuesday and into a scene you have refined for years.' },
    { cat: 'Maladaptive Daydreaming', title: 'Coming Back Down to an Ordinary Room', img: EXTRA_IMAGES[3], excerpt: 'The quiet ache of taking off your headphones and realizing the afternoon has already turned to dusk.' },
    { cat: 'Maladaptive Daydreaming', title: 'Characters No One Else Will Ever Meet', img: EXTRA_IMAGES[4], excerpt: 'Why the people who live only inside our heads can sometimes feel more familiar than our neighbors.' },
    { cat: 'Maladaptive Daydreaming', title: 'Living Two Lives at the Same Time', img: EXTRA_IMAGES[5], excerpt: 'Answering emails and nodding at dinner while a whole other story waits patiently for you to return.' },

    // 03. Feeling Watched
    { cat: 'Feeling Watched', title: 'Walking Outside Under an Invisible Spotlight', img: 'images/photo-raincity.jpg', excerpt: 'That sudden, sharp awareness of how you walk, where your hands go, and who might be glancing your way.' },
    { cat: 'Feeling Watched', title: 'Forgetting How to Walk Naturally Across a Quiet Street', img: 'images/photo-stairs.jpg', excerpt: 'The strange moment when an automatic movement turns manual because someone is approaching from ahead.' },
    { cat: 'Feeling Watched', title: 'Sitting Alone in a Café Without Looking Lonely', img: EXTRA_IMAGES[6], excerpt: 'Why we check our phones ten times in five minutes just to look like we belong in the room.' },
    { cat: 'Feeling Watched', title: 'The Relief of Turning a Corner Out of Sight', img: EXTRA_IMAGES[7], excerpt: 'How your shoulders physically drop the exact second you know no one can see you anymore.' },
    { cat: 'Feeling Watched', title: 'Why Everyone Else Is Usually Inside Their Own Head', img: EXTRA_IMAGES[8], excerpt: 'A gentle reminder from Spotlight Effect research: the crowd is rarely watching as closely as it feels.' },

    // 04. Feeling Detached
    { cat: 'Feeling Detached', title: 'Watching Your Own Afternoon From Behind Glass', img: 'images/photo-corridor.jpg', excerpt: 'When everything looks crisp and normal, yet feels slightly distant—like a film with the sound turned down.' },
    { cat: 'Feeling Detached', title: 'The Strange Silence of Emotional Numbness', img: 'images/photo-ocean.jpg', excerpt: 'Not sad, not happy—just floating in a muted grey hallway waiting for feelings to return.' },
    { cat: 'Feeling Detached', title: 'Nodding Along While Feeling Miles Away', img: EXTRA_IMAGES[9], excerpt: 'Being physically present at a loud table while your awareness quietly hovers near the ceiling.' },
    { cat: 'Feeling Detached', title: 'Small Sensory Anchors That Bring You Back', img: EXTRA_IMAGES[10], excerpt: 'Cold water on your wrists, the texture of a mug, and quiet ways to re-enter the room.' },
    { cat: 'Feeling Detached', title: 'You Are Not Broken When You Go Quiet Inside', img: EXTRA_IMAGES[11], excerpt: 'Why the mind sometimes dims the volume when life has been too bright for too long.' },

    // 05. Uninvited Thoughts
    { cat: 'Uninvited Thoughts', title: 'The Thoughts That Knock Without Being Invited', img: 'images/photo-lampfog.jpg', excerpt: 'Why a gentle, caring person can suddenly be startled by a strange thought—and carry secret guilt over it.' },
    { cat: 'Uninvited Thoughts', title: 'A Passing Cloud Is Not the Sky', img: 'images/photo-forest.jpg', excerpt: 'Learning the difference between a random mental static flash and who you actually are.' },
    { cat: 'Uninvited Thoughts', title: 'The Secret Relief of Hearing “That Happens to Me Too”', img: EXTRA_IMAGES[12], excerpt: 'How one honest conversation can dissolve years of quiet shame about intrusive mental noise.' },
    { cat: 'Uninvited Thoughts', title: 'Why Fighting a Strange Thought Makes It Sticky', img: EXTRA_IMAGES[13], excerpt: 'The paradox of mental monitoring—and why letting an odd thought pass unargued takes away its power.' },
    { cat: 'Uninvited Thoughts', title: 'Quiet Minds Still Have Loud Static', img: EXTRA_IMAGES[14], excerpt: 'Understanding why the brain generates bizarre “what if” scenarios even on peaceful afternoons.' },

    // 06. Unspoken Feelings
    { cat: 'Unspoken Feelings', title: 'Things You Feel But Never Know How to Explain', img: 'images/photo-diary.jpg', excerpt: 'Carrying a mood that has no neat English word—and smiling anyway when someone asks how you are.' },
    { cat: 'Unspoken Feelings', title: 'Homesickness for a Place You Have Never Been', img: 'images/photo-shore.jpg', excerpt: 'That sudden twilight longing triggered by a distant window light or a quiet melody.' },
    { cat: 'Unspoken Feelings', title: 'Grieving Versions of Yourself You Outgrew', img: EXTRA_IMAGES[15], excerpt: 'Feeling tender toward the younger you who survived things without knowing how.' },
    { cat: 'Unspoken Feelings', title: 'The Loneliness Inside a Good Day', img: EXTRA_IMAGES[16], excerpt: 'Why a quiet ache can appear even when nothing is technically wrong.' },
    { cat: 'Unspoken Feelings', title: 'Sometimes, You Just Want Someone to Understand', img: EXTRA_IMAGES[17], excerpt: 'Not advice, not a five-step plan—just one quiet nod that says, “I know that feeling.”' },

    // 07. Feeling Different
    { cat: 'Feeling Different', title: 'Standing in a Crowd With an Invisible Pane of Glass', img: 'images/photo-lone.jpg', excerpt: 'Laughing at the right moments while quietly wondering if everyone else received a manual you missed.' },
    { cat: 'Feeling Different', title: 'Outgrowing Small Talk Without Meaning To', img: 'images/photo-door.jpg', excerpt: 'Why surface conversations leave some people more tired than an entire day of solitude.' },
    { cat: 'Feeling Different', title: 'The Quiet Courage of Not Pretending', img: EXTRA_IMAGES[18], excerpt: 'What shifts when you stop trying to edit your inner life to fit a noisier room.' },
    { cat: 'Feeling Different', title: 'Finding Your People in Unexpected Corners', img: EXTRA_IMAGES[19], excerpt: 'How the ones who feel most different often recognize each other in a single sentence.' },
    { cat: 'Feeling Different', title: 'Difference Is Not a Defect', img: EXTRA_IMAGES[20], excerpt: 'Why experiencing the world at a deeper frequency was never meant to be apologized for.' },

    // 08. Quiet Minds
    { cat: 'Quiet Minds', title: 'Still Water, Loud Undercurrent', img: 'images/photo-library.jpg', excerpt: 'People call you calm because your voice is low—they rarely see the symphony moving beneath.' },
    { cat: 'Quiet Minds', title: 'Why Solitude Feels Like Breathing Again', img: 'images/photo-chair.jpg', excerpt: 'Closing the door at the end of the day and watching your nervous system finally exhale.' },
    { cat: 'Quiet Minds', title: 'Noticing What Everyone Else Walks Past', img: EXTRA_IMAGES[21], excerpt: 'The shift in someone’s tone, the light on a stairwell, the quiet details that stay with you.' },
    { cat: 'Quiet Minds', title: 'The Energy Cost of Being “On”', img: EXTRA_IMAGES[22], excerpt: 'Why an hour of lively company can require three hours of quiet recovery.' },
    { cat: 'Quiet Minds', title: 'Protecting a Soft Mind in a Loud Century', img: EXTRA_IMAGES[23], excerpt: 'Building small daily rituals of silence without disappearing from the world.' },

    // 09. 3 a.m. Minds
    { cat: '3 a.m. Minds', title: 'Why Everything Feels Twice as Heavy After Midnight', img: 'images/photo-lamp.jpg', excerpt: 'The biology of the late-night mind—and why 3 a.m. is the worst hour to judge your entire life.' },
    { cat: '3 a.m. Minds', title: 'Ceiling-Staring and the Archive of Old Regrets', img: 'images/photo-stripes.jpg', excerpt: 'Why your brain decides 2:47 a.m. is the ideal time to replay an awkward sentence from 2019.' },
    { cat: '3 a.m. Minds', title: 'The Strange Peace of an Awake City', img: EXTRA_IMAGES[24], excerpt: 'Standing by the window when the streetlights hum and feeling less alone in the dark.' },
    { cat: '3 a.m. Minds', title: 'Writing Down a Thought So You Can Put It Down', img: 'images/photo-notebook.jpg', excerpt: 'How moving a circling worry onto paper tells a tired mind it no longer has to stand guard.' },
    { cat: '3 a.m. Minds', title: 'Morning Always Changes the Lighting', img: EXTRA_IMAGES[25], excerpt: 'Remembering how problems that looked permanent at 3 a.m. shrink the moment sunlight hits the floor.' },

    // 10. Invisible Weight
    { cat: 'Invisible Weight', title: 'The Quiet Fatigue of Always Being “The Strong One”', img: 'images/photo-bench.jpg', excerpt: 'When everyone leans on your steadiness, and no one thinks to ask how heavy your own bag is.' },
    { cat: 'Invisible Weight', title: 'Smiling Smoothly While Running on Empty', img: 'images/photo-kitchen.jpg', excerpt: 'The invisible labor of keeping your face warm so nobody around you has to worry.' },
    { cat: 'Invisible Weight', title: 'Putting Down the Armor for Ten Minutes', img: EXTRA_IMAGES[26], excerpt: 'What it feels like to admit—even just to yourself—that today took more out of you than expected.' },
    { cat: 'Invisible Weight', title: 'Rest That Actually Reaches Your Mind', img: EXTRA_IMAGES[27], excerpt: 'Why scrolling in bed leaves you drained, and what genuine emotional exhale looks like.' },
    { cat: 'Invisible Weight', title: 'You Do Not Have to Earn Your Place by Carrying Everything', img: 'images/photo-hero.jpg', excerpt: 'A quiet permission slip to be human, unfinished, and occasionally tired.' }
  ];

  function buildFullEssay(seed) {
    return [
      `${seed.excerpt} Most people who live with this rarely announce it out loud. From across a room, they look entirely composed—answering messages on time, holding down ordinary routines, nodding through small talk—while carrying a whole second weather system just behind their eyes.`,
      `What makes ${seed.cat.toLowerCase()} feel so isolating is not only the experience itself, but the quiet conviction that you must be the only person wired this way. You watch other people move through an afternoon effortlessly and assume their minds are as calm as their posture looks. Slowly, you learn to keep your inner world tucked behind polite, rehearsed answers.`,
      `In reality, the human mind was never built to be a tidy filing cabinet. When we are tired, sensitive to detail, or longing for a deeper kind of safety, our thoughts naturally loop, rehearse, daydream, or pull back behind glass. None of it means you are broken; it means your mind is working overtime to make sense of a loud world.`,
      `There is a particular kind of relief that arrives the first time you read a sentence that mirrors something you thought was strictly private. Nothing outside your window changes, yet the room suddenly feels larger. The weight does not vanish overnight, but the secrecy around it loosens its grip.`,
      `You do not need to force yourself into instant stillness or explain every layer of what you feel to people who are not ready to listen. Sometimes the gentlest step is simply recognizing the pattern with kindness—naming it quietly, letting your shoulders drop, and remembering that somewhere tonight, someone else knows this exact feeling too.`
    ];
  }

  const INITIAL_ARTICLES = STORY_SEEDS.map((seed, idx) => {
    const exp = EXPERIENCES.find(e => e.name === seed.cat) || EXPERIENCES[0];
    const day = String(Math.max(1, 28 - (idx % 26))).padStart(2, '0');
    const months = ['November', 'October', 'September'];
    return {
      id: `story-${idx + 1}`,
      slug: slugify(seed.title),
      status: 'Published',
      storyType: 'composite',
      title: seed.title,
      category: seed.cat,
      author: 'NoEntity Editorial',
      readTime: `${6 + (idx % 4)} min read`,
      date: `${months[idx % 3]} ${day}, 2026`,
      resonances: 0,
      image: seed.img,
      excerpt: seed.excerpt,
      researchNote: exp.research,
      sources: [],
      content: buildFullEssay(seed)
    };
  });

  global.NOENTITY_DATA = {
    COVER_PRESETS,
    EXPERIENCES,
    EXTRA_IMAGES,
    STORY_SEEDS,
    INITIAL_ARTICLES,
    buildFullEssay,
    getFallbackImg,
    handleImgFallback,
    resolveAssetUrl,
    sanitizeExternalUrl,
    escapeHTML,
    escapeAttr,
    slugify,
    normalizeStoryType
  };
})(window);
