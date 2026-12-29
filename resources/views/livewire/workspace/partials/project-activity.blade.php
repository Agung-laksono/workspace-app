                    {{-- 6. Activity & Comments --}}
                    @php
                        $commentsList = $selectedProject['comments'] ?? [];
                        $commentCount = count($commentsList);
                    @endphp
                    <div class="flex items-start gap-4">
                        <div class="mt-1 p-2 bg-zinc-100 dark:bg-zinc-800/80 rounded-xl border border-zinc-200 dark:border-zinc-700 text-zinc-500 dark:text-zinc-400 shadow-sm">
                            <flux:icon.chat-bubble-left-right class="w-5 h-5" />
                        </div>
                        <div class="flex-1 min-w-0 space-y-6">
                            <div class="flex items-center justify-between mb-2">
                                <div class="flex items-center gap-2.5">
                                    <h3 class="text-lg font-bold text-zinc-900 dark:text-zinc-100 tracking-tight">Activity</h3>
                                    @if($commentCount > 0)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200/80 dark:border-zinc-700">
                                            {{ $commentCount }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            {{-- Activity List --}}
                            <div class="space-y-4 pt-1 mb-6">
                                @forelse($commentsList as $comment)
                                    @php
                                        $commentAuthorName = $comment['user']['name'] ?? 'Unknown';
                                        $commentAuthorAvatar = $comment['user']['avatar'] ?? null;
                                        $isMentionedMe = auth()->check() && preg_match('/@\[[^\]]+\]\(user:' . auth()->id() . '\)/', (string) ($comment['content'] ?? ''));

                                        $refType = null;
                                        $refId = null;
                                        $refTitle = null;
                                        $contentToDisplay = $comment['content'] ?? '';

                                        if (preg_match('/^\[REF:([^:]+):([A-Za-z0-9_-]+)\|([^\]]+)\]\s*/', $contentToDisplay, $matches)) {
                                            $refType = $matches[1];
                                            $refId = $matches[2];
                                            $refTitle = $matches[3];
                                            $contentToDisplay = preg_replace('/^\[REF:[^\]]+\]\s*/', '', $contentToDisplay);
                                        }
                                    @endphp
                                    <div wire:key="comment-{{ $comment['id'] }}"
                                         id="comment-{{ $comment['id'] }}"
                                         class="flex gap-3 group transition-all duration-500 rounded-2xl -mx-2.5 p-2.5">
                                        {{-- Author Avatar --}}
                                        <div class="shrink-0 w-9 h-9 rounded-full bg-gradient-to-br from-zinc-100 to-zinc-200 dark:from-zinc-800 dark:to-zinc-700 border-2 border-white dark:border-zinc-900 shadow-sm flex items-center justify-center font-bold text-sm text-zinc-700 dark:text-zinc-300 mt-0.5 overflow-hidden">
                                            @if(!empty($commentAuthorAvatar))
                                                <img src="{{ \Illuminate\Support\Facades\Storage::url($commentAuthorAvatar) }}" alt="{{ $commentAuthorName }}" class="w-full h-full object-cover">
                                            @else
                                                {{ mb_substr($commentAuthorName, 0, 1) }}
                                            @endif
                                        </div>

                                        <div class="flex-1 min-w-0 space-y-1.5"
                                             x-data="{ editing: false, editContent: {{ Js::from($this->formatCommentForEdit($comment['content'] ?? '')) }} }">
                                            {{-- Comment Header --}}
                                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                <span class="font-bold text-sm text-zinc-900 dark:text-zinc-100">{{ $commentAuthorName }}</span>
                                                <span class="text-[11px] text-zinc-500 dark:text-zinc-400 font-medium" title="{{ \Carbon\Carbon::parse($comment['created_at'])->format('d M Y, H:i') }}">
                                                    {{ \Carbon\Carbon::parse($comment['created_at'])->diffForHumans() }}
                                                </span>
                                                @if(($comment['updated_at'] ?? '') !== ($comment['created_at'] ?? ''))
                                                    <span class="text-[10px] text-zinc-400 italic">(edited)</span>
                                                @endif
                                                @if(!empty($comment['parent_id']))
                                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-semibold bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/25">
                                                        <flux:icon.arrow-uturn-left class="w-2.5 h-2.5" />
                                                        Membalas {{ $comment['parent']['user']['name'] ?? 'komentar' }}
                                                    </span>
                                                @endif
                                                @if($isMentionedMe)
                                                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md text-[10px] font-semibold bg-amber-100/90 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 border border-amber-300/80 dark:border-amber-500/30">
                                                        @ Menyebut Anda
                                                    </span>
                                                @endif
                                            </div>

                                            {{-- View Mode --}}
                                            <div x-show="!editing" class="space-y-1.5">
                                                <div class="rounded-2xl rounded-tl-md px-4 py-3 shadow-sm border inline-block max-w-full transition-colors {{ $isMentionedMe ? 'bg-amber-50/40 dark:bg-amber-950/15 border-amber-300/80 dark:border-amber-500/40 ring-1 ring-amber-400/20' : 'bg-white dark:bg-zinc-800/90 border-zinc-200/90 dark:border-zinc-700/80' }}">
                                                    {{-- Quoted Parent Reply Card (Integrated inside comment bubble) --}}
                                                    @if(!empty($comment['parent_id']))
                                                        @if(!empty($comment['parent']))
                                                            @php
                                                                $parentAuthorName = $comment['parent']['user']['name'] ?? 'Unknown';
                                                                $parentAuthorAvatar = $comment['parent']['user']['avatar'] ?? null;
                                                            @endphp
                                                            <div @click="let el = document.getElementById('comment-{{ $comment['parent_id'] }}'); if(el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.classList.add('ring-2', 'ring-indigo-500/60', 'bg-indigo-50/80', 'dark:bg-indigo-950/40'); setTimeout(() => el.classList.remove('ring-2', 'ring-indigo-500/60', 'bg-indigo-50/80', 'dark:bg-indigo-950/40'), 2000); }"
                                                                 class="mb-2.5 border-l-[3px] border-indigo-500 dark:border-indigo-400 bg-zinc-50/90 dark:bg-zinc-900/70 hover:bg-indigo-50/60 dark:hover:bg-indigo-950/40 border border-zinc-200/70 dark:border-zinc-700/60 rounded-r-xl rounded-l-sm px-3 py-2 cursor-pointer transition-all group/quote max-w-full"
                                                                 title="Klik untuk melihat komentar asli">
                                                                <div class="flex items-center justify-between gap-3 mb-0.5">
                                                                    <div class="flex items-center gap-1.5 min-w-0">
                                                                        <div class="shrink-0 w-4 h-4 rounded-full bg-indigo-100 dark:bg-indigo-500/20 flex items-center justify-center text-[9px] font-bold text-indigo-700 dark:text-indigo-300 overflow-hidden">
                                                                            @if(!empty($parentAuthorAvatar))
                                                                                <img src="{{ \Illuminate\Support\Facades\Storage::url($parentAuthorAvatar) }}" alt="{{ $parentAuthorName }}" class="w-full h-full object-cover">
                                                                            @else
                                                                                {{ mb_substr($parentAuthorName, 0, 1) }}
                                                                            @endif
                                                                        </div>
                                                                        <span class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 truncate">{{ $parentAuthorName }}</span>
                                                                        @if(!empty($comment['parent']['created_at']))
                                                                            <span class="text-[10px] text-zinc-400 dark:text-zinc-500 shrink-0">{{ \Carbon\Carbon::parse($comment['parent']['created_at'])->diffForHumans() }}</span>
                                                                        @endif
                                                                    </div>
                                                                    <span class="inline-flex items-center gap-0.5 text-[10px] font-medium text-indigo-500 dark:text-indigo-400 opacity-0 group-hover/quote:opacity-100 transition-opacity shrink-0">
                                                                        Lihat
                                                                        <flux:icon.arrow-up-right class="w-3 h-3" />
                                                                    </span>
                                                                </div>
                                                                <div class="text-xs text-zinc-600 dark:text-zinc-400 line-clamp-2 leading-snug">
                                                                    {{ $this->formatCommentPreview($comment['parent']['content'] ?? '', 120) }}
                                                                </div>
                                                            </div>
                                                        @else
                                                            <div class="mb-2.5 border-l-[3px] border-zinc-300 dark:border-zinc-600 bg-zinc-50 dark:bg-zinc-900/50 rounded-r-lg px-2.5 py-1.5 text-xs text-zinc-400 dark:text-zinc-500 italic">
                                                                Membalas komentar yang telah dihapus
                                                            </div>
                                                        @endif
                                                    @endif

                                                    {{-- Referenced Item Quote Card --}}
                                                    @if($refType)
                                                        <div @click="let el = document.getElementById({{ Js::from($refId) }}); if(el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.classList.add('ring-4', 'ring-amber-500/50'); setTimeout(() => el.classList.remove('ring-4', 'ring-amber-500/50'), 2000); }"
                                                             class="mb-2.5 border-l-[3px] border-amber-500 dark:border-amber-400 bg-amber-50/60 dark:bg-amber-950/20 hover:bg-amber-50 dark:hover:bg-amber-950/35 border border-amber-200/70 dark:border-amber-700/40 rounded-r-xl rounded-l-sm px-3 py-2 cursor-pointer transition-all group/ref max-w-full"
                                                             title="Klik untuk melihat referensi asli">
                                                            <div class="flex items-center justify-between gap-2 text-xs font-semibold text-amber-700 dark:text-amber-400 mb-0.5">
                                                                <span class="inline-flex items-center gap-1">
                                                                    <flux:icon.link class="w-3 h-3" />
                                                                    Mereferensikan {{ ucfirst($refType) }}
                                                                </span>
                                                                <flux:icon.arrow-up-right class="w-3 h-3 opacity-0 group-hover/ref:opacity-100 transition-opacity" />
                                                            </div>
                                                            <div class="text-xs text-zinc-600 dark:text-zinc-300 truncate">{{ $refTitle }}</div>
                                                        </div>
                                                    @endif

                                                    {{-- Formatted Comment Body --}}
                                                    <div class="text-sm text-zinc-700 dark:text-zinc-200 leading-relaxed break-words">
                                                        {!! $this->formatCommentContent($contentToDisplay) !!}
                                                    </div>
                                                </div>

                                                {{-- Comment Actions --}}
                                                <div class="flex items-center gap-3.5 pl-1 text-[11px] text-zinc-400 dark:text-zinc-500 font-semibold opacity-100 lg:opacity-0 group-hover:opacity-100 focus-within:opacity-100 transition-opacity">
                                                    <button type="button"
                                                            wire:click="$set('replyToCommentId', {{ $comment['id'] }})"
                                                            x-on:click="$dispatch('focus-comment-textarea')"
                                                            class="inline-flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                                                        <flux:icon.arrow-uturn-left class="w-3 h-3" />
                                                        <span>Reply</span>
                                                    </button>
                                                    @if(auth()->id() === ($comment['user_id'] ?? null))
                                                        <button type="button"
                                                                @click="editing = true; editContent = {{ Js::from($this->formatCommentForEdit($comment['content'] ?? '')) }}; $nextTick(() => $refs.editTextarea?.focus())"
                                                                class="inline-flex items-center gap-1 hover:text-zinc-700 dark:hover:text-zinc-300 transition-colors">
                                                            <flux:icon.pencil class="w-3 h-3" />
                                                            <span>Edit</span>
                                                        </button>
                                                        <button type="button"
                                                                wire:click="deleteComment({{ $comment['id'] }})"
                                                                wire:confirm="Hapus komentar ini?"
                                                                class="inline-flex items-center gap-1 hover:text-red-600 dark:hover:text-red-400 transition-colors">
                                                            <flux:icon.trash class="w-3 h-3" />
                                                            <span>Delete</span>
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>

                                            {{-- Edit Mode --}}
                                            <div x-show="editing" x-cloak x-transition class="space-y-2">
                                                <div class="bg-white dark:bg-zinc-900 border border-indigo-300 dark:border-indigo-500/50 rounded-2xl shadow-sm overflow-hidden ring-4 ring-indigo-500/10">
                                                    <textarea x-ref="editTextarea"
                                                              x-model="editContent"
                                                              rows="3"
                                                              @keydown.meta.enter.prevent="if(editContent.trim()) $wire.editComment({{ $comment['id'] }}, editContent).then(() => { editing = false })"
                                                              @keydown.ctrl.enter.prevent="if(editContent.trim()) $wire.editComment({{ $comment['id'] }}, editContent).then(() => { editing = false })"
                                                              @keydown.escape="editing = false"
                                                              placeholder="Edit komentar..."
                                                              class="w-full border-none focus:ring-0 focus:outline-none text-sm bg-transparent p-3.5 resize-none text-zinc-800 dark:text-zinc-200 placeholder:text-zinc-400"></textarea>
                                                    <div class="bg-zinc-50/80 dark:bg-zinc-800/50 px-3 py-2 flex justify-between items-center gap-2 border-t border-zinc-100 dark:border-zinc-800">
                                                        <span class="text-[11px] text-zinc-400 dark:text-zinc-500 hidden sm:inline">Gunakan @Nama untuk mention • Ctrl/Cmd+Enter simpan</span>
                                                        <div class="flex items-center gap-2 ml-auto">
                                                            <flux:button size="sm" variant="ghost" @click="editing = false">Batal</flux:button>
                                                            <flux:button size="sm" variant="primary" class="rounded-lg font-semibold"
                                                                @click="$wire.editComment({{ $comment['id'] }}, editContent).then(() => { editing = false })"
                                                                x-bind:disabled="!editContent.trim()">
                                                                Simpan
                                                            </flux:button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center py-8 px-4 rounded-2xl border border-dashed border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/30">
                                        <flux:icon.chat-bubble-left-ellipsis class="w-8 h-8 mx-auto text-zinc-300 dark:text-zinc-600 mb-2" />
                                        <p class="text-zinc-500 dark:text-zinc-400 text-sm font-medium">Belum ada komentar. Mulai diskusi atau @mention rekan tim Anda!</p>
                                    </div>
                                @endforelse
                            </div>

                            {{-- Add Comment Form --}}
                            @once
                                <style>
                                    emoji-picker { --background: white; --border-color: #e4e4e7; width: 100%; max-width: 320px; }
                                    .dark emoji-picker { --background: #18181b; --border-color: #3f3f46; --category-font-color: #a1a1aa; }
                                </style>
                            @endonce

                            <div class="sticky bottom-0 bg-white dark:bg-zinc-900 pt-3 pb-2 z-10 border-t border-zinc-100 dark:border-zinc-800/80">
                                <div class="flex items-start gap-3"
                                     wire:key="comment-form-{{ $selectedProject['id'] ?? 'none' }}"
                                     @reply-comment.window="insertMention($event.detail.name)"
                                     x-data='{
                                         showEmojiPicker: false,
                                         mentionOpen: false,
                                         mentionMode: "typing",
                                         mentionQuery: "",
                                         mentionStartIndex: null,
                                         mentionActiveIndex: 0,
                                         mentionSearch: "",
                                         commentDraft: "",
                                         users: @js($workspaceUsers ?? []),

                                         init() {
                                             this.commentDraft = this.$wire.newComment || "";
                                             this.$watch("$wire.newComment", (val) => {
                                                 this.commentDraft = val || "";
                                             });

                                             if (!customElements.get("emoji-picker")) {
                                                 let s = document.createElement("script");
                                                 s.type = "module";
                                                 s.src = "https://cdn.jsdelivr.net/npm/emoji-picker-element@1/index.js";
                                                 document.head.appendChild(s);
                                             }

                                             this.$refs.emojiPicker?.addEventListener("emoji-click", event => {
                                                 let textarea = this.$refs.textarea;
                                                 let start = textarea.selectionStart ?? textarea.value.length;
                                                 let end = textarea.selectionEnd ?? textarea.value.length;
                                                 let text = textarea.value;
                                                 let updated = text.slice(0, start) + event.detail.unicode + text.slice(end);
                                                 textarea.value = updated;
                                                 this.commentDraft = updated;
                                                 let nextPos = start + event.detail.unicode.length;
                                                 textarea.focus();
                                                 textarea.setSelectionRange(nextPos, nextPos);
                                                 textarea.dispatchEvent(new Event("input", { bubbles: true }));
                                                 this.showEmojiPicker = false;
                                             });
                                         },

                                         get filteredUsers() {
                                             let q = (this.mentionMode === "button" ? this.mentionSearch : this.mentionQuery).trim().toLowerCase();
                                             if (!q) return this.users;
                                             return this.users.filter(u =>
                                                 (u.name && u.name.toLowerCase().includes(q)) ||
                                                 (u.email && u.email.toLowerCase().includes(q))
                                             );
                                         },

                                         get detectedMentions() {
                                             let text = (this.commentDraft || "").toLowerCase();
                                             if (!text.includes("@")) return [];
                                             let sorted = [...this.users].sort((a, b) => (b.name?.length || 0) - (a.name?.length || 0));
                                             let found = [];
                                             let masked = text;
                                             for (let u of sorted) {
                                                 if (!u.name) continue;
                                                 let escaped = u.name.toLowerCase().replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
                                                 let re = new RegExp("(^|[\\s(\\[{\"\x27])@" + escaped + "(?=$|[\\s.,!?:;\\)\\]}\"\x27])", "i");
                                                 if (re.test(masked)) {
                                                     found.push(u);
                                                     masked = masked.replace(re, "$1 ");
                                                 }
                                             }
                                             return found;
                                         },

                                         onTextareaInput(e) {
                                             this.commentDraft = e.target.value;
                                             this.checkMentionTrigger();
                                         },

                                         checkMentionTrigger() {
                                             let ta = this.$refs.textarea;
                                             if (!ta) return;
                                             let pos = ta.selectionStart ?? ta.value.length;
                                             let before = ta.value.slice(0, pos);
                                             let match = before.match(/(?:^|[\s(\[{"\x27])@([^\n@]{0,30})$/);

                                             if (match) {
                                                 let query = match[1];
                                                 let atPos = before.lastIndexOf("@");
                                                 let hasMatches = this.users.some(u => u.name && u.name.toLowerCase().includes(query.trim().toLowerCase()));

                                                 // Close automatically once user types space after a non-matching phrase
                                                 if (query.includes(" ") && !hasMatches) {
                                                     if (this.mentionMode === "typing") {
                                                         this.mentionOpen = false;
                                                     }
                                                     return;
                                                 }

                                                 this.mentionMode = "typing";
                                                 this.mentionQuery = query;
                                                 this.mentionStartIndex = atPos;
                                                 this.mentionActiveIndex = 0;
                                                 this.mentionOpen = true;
                                                 this.showEmojiPicker = false;
                                             } else if (this.mentionMode === "typing") {
                                                 this.mentionOpen = false;
                                                 this.mentionQuery = "";
                                                 this.mentionStartIndex = null;
                                             }
                                         },

                                         toggleMentionButton() {
                                             if (this.mentionOpen && this.mentionMode === "button") {
                                                 this.closeMention();
                                                 return;
                                             }
                                             this.mentionMode = "button";
                                             this.mentionSearch = "";
                                             this.mentionActiveIndex = 0;
                                             this.mentionOpen = true;
                                             this.showEmojiPicker = false;
                                             this.$nextTick(() => this.$refs.mentionSearchInput?.focus());
                                         },

                                         closeMention() {
                                             this.mentionOpen = false;
                                             this.mentionQuery = "";
                                             this.mentionSearch = "";
                                             this.mentionStartIndex = null;
                                             this.mentionActiveIndex = 0;
                                         },

                                         onTextareaKeydown(e) {
                                             if (this.mentionOpen && this.mentionMode === "typing") {
                                                 let list = this.filteredUsers;
                                                 if (e.key === "ArrowDown") {
                                                     e.preventDefault();
                                                     if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex + 1) % list.length;
                                                     this.scrollActiveMentionIntoView();
                                                     return;
                                                 }
                                                 if (e.key === "ArrowUp") {
                                                     e.preventDefault();
                                                     if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex - 1 + list.length) % list.length;
                                                     this.scrollActiveMentionIntoView();
                                                     return;
                                                 }
                                                 if ((e.key === "Enter" || e.key === "Tab") && list.length > 0) {
                                                     e.preventDefault();
                                                     let chosen = list[this.mentionActiveIndex] || list[0];
                                                     if (chosen) this.insertMention(chosen.name);
                                                     return;
                                                 }
                                                 if (e.key === "Escape") {
                                                     e.preventDefault();
                                                     this.closeMention();
                                                     return;
                                                 }
                                             }

                                             if ((e.metaKey || e.ctrlKey) && e.key === "Enter") {
                                                 e.preventDefault();
                                                 if (this.commentDraft.trim() || this.$wire.commentAttachmentFile) {
                                                     this.$wire.addComment();
                                                 }
                                             }
                                         },

                                         onButtonSearchKeydown(e) {
                                             let list = this.filteredUsers;
                                             if (e.key === "ArrowDown") {
                                                 e.preventDefault();
                                                 if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex + 1) % list.length;
                                                 this.scrollActiveMentionIntoView();
                                             } else if (e.key === "ArrowUp") {
                                                 e.preventDefault();
                                                 if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex - 1 + list.length) % list.length;
                                                 this.scrollActiveMentionIntoView();
                                             } else if (e.key === "Enter" && list.length > 0) {
                                                 e.preventDefault();
                                                 let chosen = list[this.mentionActiveIndex] || list[0];
                                                 if (chosen) this.insertMention(chosen.name);
                                             } else if (e.key === "Escape") {
                                                 e.preventDefault();
                                                 this.closeMention();
                                                 this.$refs.textarea?.focus();
                                             }
                                         },

                                         scrollActiveMentionIntoView() {
                                             this.$nextTick(() => {
                                                 let container = this.$refs.mentionList;
                                                 if (!container) return;
                                                 let activeEl = container.querySelector("[data-mention-active=true]");
                                                 if (activeEl) activeEl.scrollIntoView({ block: "nearest" });
                                             });
                                         },

                                         insertMention(name) {
                                             let ta = this.$refs.textarea;
                                             if (!ta) return;
                                             let text = ta.value;
                                             let start = ta.selectionStart ?? text.length;
                                             let end = ta.selectionEnd ?? text.length;

                                             let updated = "";
                                             let newCursorPos = 0;

                                             if (this.mentionOpen && this.mentionMode === "typing" && this.mentionStartIndex !== null) {
                                                 let insertion = "@" + name + " ";
                                                 updated = text.slice(0, this.mentionStartIndex) + insertion + text.slice(end);
                                                 newCursorPos = this.mentionStartIndex + insertion.length;
                                             } else {
                                                 let needsSpace = start > 0 && !/[\s(\[{"\x27]/.test(text[start - 1]);
                                                 let insertion = (needsSpace ? " @" : "@") + name + " ";
                                                 updated = text.slice(0, start) + insertion + text.slice(end);
                                                 newCursorPos = start + insertion.length;
                                             }

                                             ta.value = updated;
                                             this.commentDraft = updated;
                                             this.closeMention();
                                             ta.focus();
                                             ta.setSelectionRange(newCursorPos, newCursorPos);
                                             ta.dispatchEvent(new Event("input", { bubbles: true }));
                                         },

                                         highlightMatch(name) {
                                             let safe = String(name || "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
                                             let q = (this.mentionMode === "button" ? this.mentionSearch : this.mentionQuery).trim();
                                             if (!q) return safe;
                                             let escapedQ = q.replace(/[.*+?^${}()|[\]\\]/g, "\\$&").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
                                             return safe.replace(new RegExp("(" + escapedQ + ")", "ig"), "<mark class=\"bg-indigo-100 dark:bg-indigo-500/30 text-indigo-700 dark:text-indigo-200 rounded px-0.5 font-bold\">$1</mark>");
                                         }
                                     }'>
                                    <div class="shrink-0 w-9 h-9 rounded-full bg-gradient-to-br from-indigo-100 to-purple-100 dark:from-indigo-500/20 dark:to-purple-500/20 border-2 border-white dark:border-zinc-900 shadow-sm flex items-center justify-center text-sm font-bold text-indigo-700 dark:text-indigo-300 mt-0.5 overflow-hidden">
                                        @if(auth()->user()->avatar)
                                            <img src="{{ \Illuminate\Support\Facades\Storage::url(auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}" class="w-full h-full object-cover">
                                        @else
                                            {{ mb_substr(auth()->user()->name, 0, 1) }}
                                        @endif
                                    </div>

                                    <div class="flex-1 min-w-0 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-2xl shadow-sm focus-within:border-indigo-400 focus-within:ring-4 focus-within:ring-indigo-500/10 transition-all relative">
                                        {{-- Reply Target Banner --}}
                                        @if($replyToCommentId)
                                            @php $parentComment = collect($commentsList)->firstWhere('id', $replyToCommentId); @endphp
                                            @if($parentComment)
                                                @php
                                                    $replyTargetName = $parentComment['user']['name'] ?? 'Seseorang';
                                                    $replyTargetAvatar = $parentComment['user']['avatar'] ?? null;
                                                @endphp
                                                <div class="px-3.5 py-2.5 bg-indigo-50/80 dark:bg-indigo-950/40 border-b border-indigo-100 dark:border-indigo-900/60 border-l-4 border-l-indigo-500 flex justify-between items-center gap-3 rounded-t-2xl">
                                                    <div class="flex items-start gap-2.5 flex-1 min-w-0">
                                                        <div class="shrink-0 mt-0.5 p-1 rounded-md bg-indigo-100 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400">
                                                            <flux:icon.arrow-uturn-left class="w-3.5 h-3.5" />
                                                        </div>
                                                        <div class="flex-1 min-w-0">
                                                            <div class="flex items-center gap-1.5 mb-0.5">
                                                                <div class="shrink-0 w-4 h-4 rounded-full bg-indigo-200 dark:bg-indigo-500/30 flex items-center justify-center text-[9px] font-bold text-indigo-700 dark:text-indigo-300 overflow-hidden">
                                                                    @if(!empty($replyTargetAvatar))
                                                                        <img src="{{ \Illuminate\Support\Facades\Storage::url($replyTargetAvatar) }}" alt="{{ $replyTargetName }}" class="w-full h-full object-cover">
                                                                    @else
                                                                        {{ mb_substr($replyTargetName, 0, 1) }}
                                                                    @endif
                                                                </div>
                                                                <span class="text-xs font-semibold text-indigo-700 dark:text-indigo-300 truncate">Membalas {{ $replyTargetName }}</span>
                                                            </div>
                                                            <span class="text-zinc-600 dark:text-zinc-400 text-xs block truncate">{{ $this->formatCommentPreview($parentComment['content'] ?? '', 90) }}</span>
                                                        </div>
                                                    </div>
                                                    <button type="button" wire:click="cancelReply" class="shrink-0 p-1 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-indigo-100/70 dark:hover:bg-indigo-900/50 transition-colors rounded-lg" title="Batalkan balasan">
                                                        <flux:icon.x-mark class="w-4 h-4"/>
                                                    </button>
                                                </div>
                                            @endif
                                        @endif

                                        {{-- Reference Banner --}}
                                        @if($referenceItem)
                                            <div class="px-3.5 py-2.5 bg-amber-50/70 dark:bg-amber-950/30 border-b border-amber-100 dark:border-amber-900/50 border-l-4 border-l-amber-500 flex justify-between items-center gap-3 {{ $replyToCommentId ? '' : 'rounded-t-2xl' }}">
                                                <div class="flex-1 min-w-0">
                                                    <span class="text-xs font-semibold text-amber-700 dark:text-amber-400 flex items-center gap-1 mb-0.5">
                                                        <flux:icon.link class="w-3 h-3" />
                                                        Mereferensikan {{ ucfirst($referenceItem['type']) }}
                                                    </span>
                                                    <span class="text-zinc-600 dark:text-zinc-300 text-xs block truncate">{{ $referenceItem['title'] }}</span>
                                                </div>
                                                <button type="button" wire:click="cancelReference" class="shrink-0 p-1 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-amber-100/70 dark:hover:bg-amber-900/40 transition-colors rounded-lg" title="Hapus referensi">
                                                    <flux:icon.x-mark class="w-4 h-4"/>
                                                </button>
                                            </div>
                                        @endif

                                        {{-- Attachment Preview Banner --}}
                                        @if($commentAttachmentFile)
                                            <div class="px-3.5 py-2 bg-indigo-50/50 dark:bg-indigo-900/15 border-b border-indigo-100 dark:border-indigo-800/30 flex items-center justify-between text-sm {{ ($replyToCommentId || $referenceItem) ? '' : 'rounded-t-2xl' }}">
                                                <div class="flex items-center gap-2 text-indigo-700 dark:text-indigo-400 min-w-0">
                                                    <flux:icon.document class="w-4 h-4 shrink-0"/>
                                                    <span class="truncate font-medium text-xs">{{ $commentAttachmentFile->getClientOriginalName() }}</span>
                                                </div>
                                                <button wire:click="$set('commentAttachmentFile', null)" type="button" class="p-1 hover:bg-indigo-100 dark:hover:bg-indigo-800/50 rounded-lg text-indigo-400 hover:text-indigo-600 dark:hover:text-indigo-300 transition-colors shrink-0">
                                                    <flux:icon.x-mark class="w-4 h-4"/>
                                                </button>
                                            </div>
                                        @endif

                                        {{-- Textarea --}}
                                        <textarea x-ref="textarea"
                                            @input="onTextareaInput($event)"
                                            @click="checkMentionTrigger()"
                                            @keydown="onTextareaKeydown($event)"
                                            @focus-comment-textarea.window="
                                                $el.focus();
                                                $el.scrollIntoView({behavior: 'smooth', block: 'center'});
                                            "
                                            wire:model="newComment"
                                            placeholder="{{ $replyToCommentId ? 'Tulis balasan... (Ketik @ untuk mention)' : 'Tulis komentar... (Ketik @ untuk mention)' }}"
                                            class="w-full border-none !border-transparent focus:!border-transparent focus:!ring-0 focus:outline-none text-sm bg-transparent p-3.5 min-h-[84px] resize-none text-zinc-800 dark:text-zinc-200 placeholder:text-zinc-400 shadow-none"></textarea>

                                        {{-- Live Detected Mentions Bar --}}
                                        <div x-show="detectedMentions.length > 0" x-cloak class="px-3.5 pb-2 flex flex-wrap items-center gap-1.5">
                                            <span class="text-[11px] font-medium text-zinc-400 dark:text-zinc-500">Menyebut:</span>
                                            <template x-for="mUser in detectedMentions" :key="'chip-' + mUser.id">
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200/80 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30">
                                                    <span class="w-3.5 h-3.5 rounded-full bg-indigo-200/80 dark:bg-indigo-500/30 flex items-center justify-center text-[8px] font-bold overflow-hidden">
                                                        <template x-if="mUser.avatar_url">
                                                            <img :src="mUser.avatar_url" :alt="mUser.name" class="w-full h-full object-cover">
                                                        </template>
                                                        <template x-if="!mUser.avatar_url">
                                                            <span x-text="mUser.name.substring(0, 1)"></span>
                                                        </template>
                                                    </span>
                                                    <span x-text="'@' + mUser.name"></span>
                                                </span>
                                            </template>
                                        </div>

                                        {{-- Emoji Picker Dropdown --}}
                                        <div x-show="showEmojiPicker" x-cloak @click.away="showEmojiPicker = false" x-transition class="absolute bottom-full left-2 mb-2 z-[99999] shadow-xl rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-700">
                                            <emoji-picker x-ref="emojiPicker"></emoji-picker>
                                        </div>

                                        {{-- Unified Mention Autocomplete & Picker Popover --}}
                                        <div x-show="mentionOpen"
                                             x-cloak
                                             @click.away="closeMention()"
                                             x-transition.opacity.duration.150ms
                                             class="absolute bottom-full left-0 mb-2 z-[99999] w-80 max-w-[calc(100vw-4rem)] bg-white dark:bg-zinc-900 shadow-2xl rounded-2xl overflow-hidden border border-zinc-200/90 dark:border-zinc-700/90 ring-1 ring-black/5 dark:ring-white/5">
                                            <div class="px-3.5 py-2 border-b border-zinc-100 dark:border-zinc-800 bg-zinc-50/90 dark:bg-zinc-800/70 flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="w-5 h-5 rounded-md bg-indigo-100 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-xs font-bold">@</span>
                                                    <span class="text-xs font-bold text-zinc-700 dark:text-zinc-200">Mention Anggota</span>
                                                </div>
                                                <span class="text-[10px] font-medium text-zinc-400 dark:text-zinc-500">↑↓ Enter</span>
                                            </div>

                                            {{-- Quick Search when triggered via @ button --}}
                                            <div x-show="mentionMode === 'button'" class="p-2 border-b border-zinc-100 dark:border-zinc-800 bg-white dark:bg-zinc-900">
                                                <div class="relative">
                                                    <flux:icon.magnifying-glass class="w-3.5 h-3.5 text-zinc-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                                                    <input x-ref="mentionSearchInput"
                                                           type="text"
                                                           x-model="mentionSearch"
                                                           @input="mentionActiveIndex = 0"
                                                           @keydown="onButtonSearchKeydown($event)"
                                                           placeholder="Cari nama atau email..."
                                                           class="w-full h-8 pl-8 pr-3 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/80 text-zinc-800 dark:text-zinc-200 placeholder:text-zinc-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-400">
                                                </div>
                                            </div>

                                            <ul x-ref="mentionList" class="max-h-56 overflow-y-auto p-1.5 space-y-0.5 custom-scrollbar">
                                                <template x-for="(user, idx) in filteredUsers" :key="user.id">
                                                    <li>
                                                        <button type="button"
                                                                :data-mention-active="idx === mentionActiveIndex ? 'true' : 'false'"
                                                                @mouseenter="mentionActiveIndex = idx"
                                                                @click="insertMention(user.name)"
                                                                :class="idx === mentionActiveIndex ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-200 ring-1 ring-indigo-200/70 dark:ring-indigo-500/30' : 'text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100/80 dark:hover:bg-zinc-800/80'"
                                                                class="w-full text-left px-2.5 py-2 rounded-xl text-sm transition-all flex items-center gap-2.5">
                                                            <div class="shrink-0 w-8 h-8 rounded-full bg-gradient-to-br from-indigo-100 to-purple-100 dark:from-indigo-500/25 dark:to-purple-500/25 border border-white dark:border-zinc-800 shadow-sm flex items-center justify-center text-indigo-700 dark:text-indigo-300 font-bold text-xs overflow-hidden">
                                                                <template x-if="user.avatar_url">
                                                                    <img :src="user.avatar_url" :alt="user.name" class="w-full h-full object-cover">
                                                                </template>
                                                                <template x-if="!user.avatar_url">
                                                                    <span x-text="user.name.substring(0, 1)"></span>
                                                                </template>
                                                            </div>
                                                            <div class="flex-1 min-w-0">
                                                                <div class="text-[13px] font-semibold truncate" x-html="highlightMatch(user.name)"></div>
                                                                <div class="text-[11px] text-zinc-400 dark:text-zinc-500 truncate" x-text="user.email"></div>
                                                            </div>
                                                            <span x-show="idx === mentionActiveIndex" class="shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-indigo-100 dark:bg-indigo-500/30 text-indigo-600 dark:text-indigo-300">@</span>
                                                        </button>
                                                    </li>
                                                </template>

                                                <li x-show="filteredUsers.length === 0" class="px-3 py-5 text-center text-xs text-zinc-400 dark:text-zinc-500">
                                                    Tidak ada anggota workspace yang cocok
                                                </li>
                                            </ul>
                                        </div>

                                        {{-- Composer Footer Toolbar --}}
                                        <div class="bg-zinc-50/80 dark:bg-zinc-800/50 px-2.5 py-2 flex justify-between items-center border-t border-zinc-100 dark:border-zinc-800 rounded-b-2xl">
                                            <div class="flex items-center gap-1 text-zinc-400">
                                                <input type="file" wire:model.live="commentAttachmentFile" id="comment-attachment" class="hidden">
                                                <button onclick="document.getElementById('comment-attachment').click()" type="button" class="p-1.5 hover:bg-zinc-200 dark:hover:bg-zinc-700 hover:text-zinc-700 dark:hover:text-zinc-200 rounded-lg transition-colors" title="Upload Lampiran">
                                                    <flux:icon.paper-clip class="w-4 h-4" />
                                                </button>
                                                <button @click="toggleMentionButton()" type="button" class="p-1.5 hover:bg-zinc-200 dark:hover:bg-zinc-700 hover:text-zinc-700 dark:hover:text-zinc-200 rounded-lg transition-colors" :class="mentionOpen ? 'bg-indigo-100 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400' : ''" title="Mention Anggota (@)">
                                                    <flux:icon.at-symbol class="w-4 h-4" />
                                                </button>
                                                <button @click="showEmojiPicker = !showEmojiPicker; if(showEmojiPicker) closeMention()" type="button" class="p-1.5 hover:bg-zinc-200 dark:hover:bg-zinc-700 hover:text-zinc-700 dark:hover:text-zinc-200 rounded-lg transition-colors" :class="showEmojiPicker ? 'bg-zinc-200 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200' : ''" title="Emoji">
                                                    <flux:icon.face-smile class="w-4 h-4" />
                                                </button>
                                                <button @click="let ta = $refs.textarea; let start = ta.selectionStart; let end = ta.selectionEnd; let text = ta.value; let insertion = '[Judul Link](https://)'; ta.value = text.slice(0, start) + insertion + text.slice(end); ta.focus(); ta.dispatchEvent(new Event('input', {bubbles: true}))" type="button" class="p-1.5 hover:bg-zinc-200 dark:hover:bg-zinc-700 hover:text-zinc-700 dark:hover:text-zinc-200 rounded-lg transition-colors" title="Sisipkan Tautan">
                                                    <flux:icon.link class="w-4 h-4" />
                                                </button>
                                            </div>
                                            <div class="flex items-center gap-2.5">
                                                <span class="text-[11px] text-zinc-400 dark:text-zinc-500 hidden sm:inline">Ctrl/Cmd+Enter</span>
                                                <flux:button wire:click="addComment" wire:loading.attr="disabled" wire:target="addComment,commentAttachmentFile" variant="primary" size="sm" class="rounded-xl shadow-sm font-semibold px-3.5">
                                                    <span wire:loading.remove wire:target="addComment" class="inline-flex items-center gap-1.5">
                                                        <span>{{ $replyToCommentId ? 'Balas' : 'Kirim' }}</span>
                                                        <flux:icon.paper-airplane class="w-3.5 h-3.5" />
                                                    </span>
                                                    <span wire:loading wire:target="addComment">Mengirim...</span>
                                                </flux:button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
