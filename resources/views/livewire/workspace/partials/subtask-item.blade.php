@php
    $levelGroupClasses = [
        1 => 'group/lvl1',
        2 => 'group/lvl2',
        3 => 'group/lvl3',
        4 => 'group/lvl4',
        5 => 'group/lvl5',
    ];
    $levelHoverClasses = [
        1 => 'lg:opacity-0 group-hover/lvl1:opacity-100',
        2 => 'lg:opacity-0 group-hover/lvl2:opacity-100',
        3 => 'lg:opacity-0 group-hover/lvl3:opacity-100',
        4 => 'lg:opacity-0 group-hover/lvl4:opacity-100',
        5 => 'lg:opacity-0 group-hover/lvl5:opacity-100',
    ];
    $currentLevelGroup = $levelGroupClasses[$level] ?? 'group/lvl5';
    $currentLevelHover = $levelHoverClasses[$level] ?? 'lg:opacity-0 group-hover/lvl5:opacity-100';
@endphp
@foreach($subtasks as $subtask)
    @php
        $canManageItem = ($isAdminOrLeader ?? false)
            || (($isOwner ?? false) && !empty($subtask['created_by']) && (int) $subtask['created_by'] === (int) auth()->id());
    @endphp
    <div wire:key="subtask-{{ $subtask['id'] }}" 
         id="subtask-{{ $subtask['id'] }}"
         data-subtask-id="{{ $subtask['id'] }}"
         x-show="!(localHideCompleted && {{ $subtask['is_completed'] ? 'true' : 'false' }})"
         class="{{ $currentLevelGroup }} relative py-1 sm:py-1.5 transition-all duration-300">
        
        {{-- Curved Connector for this child --}}
        @if($level > 1)
            <div class="absolute left-[-15px] sm:left-[-23px] top-[-8px] w-[15px] sm:w-[23px] h-[24px] sm:h-[26px] border-l-[2px] border-b-[2px] border-zinc-200 dark:border-zinc-700/80 rounded-bl-[10px] sm:rounded-bl-[12px] z-0 pointer-events-none"></div>
        @endif
        
        <div class="group/row flex items-start gap-2 sm:gap-3 relative z-10 rounded-lg px-1.5 sm:px-2 py-0.5 sm:py-1 -mx-1.5 sm:-mx-2 -my-0.5 sm:-my-1 hover:bg-zinc-100/90 dark:hover:bg-zinc-800/70 transition-colors duration-150">
            {{-- Checkbox --}}
            <div class="pt-0.5 relative flex items-center justify-center shrink-0 z-20">
                <label class="relative flex items-center justify-center {{ ($isOwner ?? false) ? 'cursor-pointer group/cb' : 'cursor-not-allowed opacity-80' }} w-4 h-4 sm:w-5 sm:h-5">
                    <input
                        type="checkbox"
                        @if($isOwner ?? false) wire:click="toggleSubtask({{ $subtask['id'] }})" @else disabled @endif
                        @if($subtask['is_completed']) checked @endif
                        class="peer sr-only"
                    />
                    {{-- Checkbox Background & Border --}}
                    <div class="absolute inset-0 rounded-[6px] border-2 border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-900 peer-checked:bg-emerald-500 peer-checked:border-emerald-500 transition-all duration-300 ease-out shadow-sm {{ ($isOwner ?? false) ? 'group-hover/cb:border-emerald-400 group-hover/cb:shadow-emerald-500/20' : '' }}"></div>
                    
                    {{-- Checkmark Icon --}}
                    <svg class="relative z-10 w-3.5 h-3.5 text-white opacity-0 peer-checked:opacity-100 scale-50 peer-checked:scale-100 transition-all duration-300 ease-out" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </label>
            </div>
            
            {{-- Text and Actions --}}
            <div class="flex-1 min-w-0" wire:key="subtask-edit-{{ $subtask['id'] }}-{{ md5($subtask['title']) }}" x-data="{
                editing: false,
                editTitle: {{ json_encode($subtask['title']) }},
                originalTitle: {{ json_encode($subtask['title']) }},
                saveRename() {
                    const trimmed = this.editTitle.trim();
                    if (trimmed !== '' && trimmed !== this.originalTitle) {
                        $wire.renameSubtask({{ $subtask['id'] }}, trimmed);
                        this.originalTitle = trimmed;
                        this.editTitle = trimmed;
                    } else {
                        this.editTitle = this.originalTitle;
                    }
                    this.editing = false;
                }
            }">
                <div class="flex items-center justify-between group/text mt-0.5">
                    
                    {{-- Display Mode --}}
                    <span x-show="!editing" class="{{ $canManageItem ? 'subtask-drag-handle cursor-grab active:cursor-grabbing' : '' }} text-[13.5px] sm:text-[15px] break-words {{ $subtask['is_completed'] ? 'text-zinc-400 dark:text-zinc-500' : 'font-medium text-zinc-700 dark:text-zinc-200' }} transition-colors duration-300 relative leading-tight">
                        <span class="relative select-none flex items-center group/title">
                            <span>{{ $subtask['title'] }}</span>
                            @if($canManageItem)
                            <button @click="editing = true; $nextTick(() => $refs.editInput.focus())" class="ml-1.5 opacity-100 lg:opacity-0 group-hover/title:opacity-100 transition-opacity text-zinc-400 hover:text-indigo-500 focus:outline-none">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                            </button>
                            @endif
                            <span class="absolute left-0 top-1/2 -translate-y-1/2 h-[1.5px] bg-zinc-400 dark:bg-zinc-500 transition-all duration-300 ease-out {{ $subtask['is_completed'] ? 'w-full opacity-100' : 'w-0 opacity-0' }}"></span>
                        </span>
                    </span>

                    {{-- Edit Mode --}}
                    @if($canManageItem)
                    <div x-show="editing" style="display: none;" class="flex-1 mr-2">
                        <input x-ref="editInput" type="text" x-model="editTitle" @keydown.enter="saveRename()" @keydown.escape="editing = false; editTitle = originalTitle" @blur="saveRename()" class="w-full text-[14px] bg-white dark:bg-zinc-800 border-zinc-300 dark:border-zinc-600 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-0.5 px-2 outline-none dark:text-white">
                    </div>
                    @endif
                    <div class="opacity-100 lg:opacity-0 group-hover/row:opacity-100 transition-opacity shrink-0 ml-2 flex items-center gap-1">
                        {{-- Subtask Assignee & Due Date quick badges/pickers (Leader/Admin only) --}}
                        @if($isAdminOrLeader ?? false)
                            <div class="hidden sm:flex items-center gap-1" @click.stop>
                                <flux:dropdown position="bottom end">
                                    <button type="button" title="Atur Penanggung Jawab Subtask" class="inline-flex items-center gap-1 h-6 px-1.5 rounded-lg text-[11px] text-zinc-500 hover:bg-zinc-200/70 dark:hover:bg-zinc-700/70 transition-colors">
                                        @if(!empty($subtask['assignee']))
                                            <span class="w-4 h-4 rounded-full bg-indigo-100 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300 text-[9px] font-bold flex items-center justify-center">{{ substr($subtask['assignee']['name'], 0, 1) }}</span>
                                        @else
                                            <flux:icon.user-plus class="w-3.5 h-3.5" />
                                        @endif
                                    </button>
                                    <flux:menu class="max-h-56 overflow-y-auto w-48">
                                        <flux:menu.heading>Assignee Subtask</flux:menu.heading>
                                        <flux:menu.item wire:click="assignSubtask({{ $subtask['id'] }}, null)">Tanpa Assignee</flux:menu.item>
                                        @foreach(($workspaceUsers ?? []) as $wUser)
                                            <flux:menu.item wire:click="assignSubtask({{ $subtask['id'] }}, {{ $wUser['id'] }})">
                                                <div class="flex items-center justify-between w-full">
                                                    <span class="truncate">{{ $wUser['name'] }}</span>
                                                    @if((int)($subtask['assignee_id'] ?? 0) === (int)$wUser['id'])
                                                        <flux:icon.check class="w-3.5 h-3.5 text-indigo-500" />
                                                    @endif
                                                </div>
                                            </flux:menu.item>
                                        @endforeach
                                    </flux:menu>
                                </flux:dropdown>
                                <label class="relative inline-flex items-center justify-center h-6 px-1.5 rounded-lg text-zinc-500 hover:bg-zinc-200/70 dark:hover:bg-zinc-700/70 cursor-pointer" title="Atur Deadline Subtask">
                                    <flux:icon.calendar class="w-3.5 h-3.5" />
                                    <input type="date" value="{{ !empty($subtask['due_date']) ? \Carbon\Carbon::parse($subtask['due_date'])->format('Y-m-d') : '' }}" @change="$wire.updateSubtaskDueDate({{ $subtask['id'] }}, $event.target.value)" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                                </label>
                            </div>
                        @endif
                        {{-- Mobile (< sm): Dropdown Menu --}}
                        <div class="sm:hidden flex items-center">
                            <flux:dropdown position="bottom end">
                                <flux:button variant="ghost" size="xs" class="text-zinc-500 h-6 w-6 !px-0 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors">
                                    <flux:icon.ellipsis-vertical class="w-4 h-4" />
                                </flux:button>
                                <flux:menu class="w-32">
                                    <flux:menu.item wire:click="setReference('checklist', 'subtask-{{ $subtask['id'] }}', {{ Js::from($subtask['title']) }})" class="!px-2 !py-1 text-xs">
                                        <div class="flex items-center gap-1.5 text-zinc-500"><flux:icon.chat-bubble-bottom-center-text class="w-3.5 h-3.5" /> Quote</div>
                                    </flux:menu.item>
                                    @if($canManageItem)
                                        <flux:menu.item wire:click="duplicateSubtask({{ $subtask['id'] }})" class="!px-2 !py-1 text-xs">
                                            <div class="flex items-center gap-1.5 text-indigo-500"><flux:icon.document-duplicate class="w-3.5 h-3.5" /> Copy</div>
                                        </flux:menu.item>
                                        <flux:menu.item wire:click="deleteSubtask({{ $subtask['id'] }})" class="!px-2 !py-1 text-xs">
                                            <div class="flex items-center gap-1.5 text-red-500"><flux:icon.trash class="w-3.5 h-3.5" /> Delete</div>
                                        </flux:menu.item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        </div>

                        {{-- Tablet & Desktop (>= sm): Inline Buttons --}}
                        <div class="hidden sm:flex items-center">
                            <flux:button variant="ghost" size="xs" wire:click="setReference('checklist', 'subtask-{{ $subtask['id'] }}', {{ Js::from($subtask['title']) }})" class="text-zinc-500 hover:bg-zinc-200/70 dark:hover:bg-zinc-700/70 h-6 px-1.5 lg:px-2 rounded-lg transition-colors mr-1">
                                <flux:icon.chat-bubble-bottom-center-text class="w-3.5 h-3.5 lg:hidden" />
                                <span class="hidden lg:inline">Quote</span>
                            </flux:button>
                            @if($canManageItem)
                                <flux:button variant="ghost" size="xs" wire:click="duplicateSubtask({{ $subtask['id'] }})" class="text-indigo-500 hover:bg-indigo-50 dark:hover:bg-indigo-900/20 h-6 px-1.5 lg:px-2 rounded-lg transition-colors">
                                    <flux:icon.document-duplicate class="w-3.5 h-3.5 lg:hidden" />
                                    <span class="hidden lg:inline">Copy</span>
                                </flux:button>
                                <flux:button variant="ghost" size="xs" wire:click="deleteSubtask({{ $subtask['id'] }})" class="text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 h-6 px-1.5 lg:px-2 rounded-lg transition-colors">
                                    <flux:icon.trash class="w-3.5 h-3.5 lg:hidden" />
                                    <span class="hidden lg:inline">Delete</span>
                                </flux:button>
                            @endif
                        </div>
                    </div>
                </div>

                @if(!empty($subtask['assignee']) || !empty($subtask['due_date']))
                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                        @if(!empty($subtask['assignee']))
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 text-[10px] font-semibold">
                                <span class="w-3.5 h-3.5 rounded-full bg-indigo-200 dark:bg-indigo-700/60 flex items-center justify-center text-[8px] font-bold">{{ substr($subtask['assignee']['name'], 0, 1) }}</span>
                                {{ $subtask['assignee']['name'] }}
                            </span>
                        @endif
                        @if(!empty($subtask['due_date']))
                            @php
                                $subDue = \Carbon\Carbon::parse($subtask['due_date'])->startOfDay();
                                $subOverdue = !$subtask['is_completed'] && $subDue->lt(\Carbon\Carbon::today());
                            @endphp
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-semibold {{ $subOverdue ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' }}">
                                <flux:icon.calendar class="w-2.5 h-2.5" />
                                {{ $subDue->format('d M') }}
                            </span>
                        @endif
                    </div>
                @endif
                
                @if($subtask['requires_input'])
                    <div class="mt-2 mb-1" x-data="{ inputValue: {{ json_encode($subtask['input_value'] ?? '') }} }">
                        <div class="flex items-center gap-2 max-w-sm bg-white dark:bg-zinc-900/50 p-1 rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm focus-within:ring-2 focus-within:ring-indigo-500/20 focus-within:border-indigo-300 transition-all duration-300">
                            <input x-model="inputValue" @if(!($isOwner ?? false)) disabled @endif placeholder="Enter value..." class="w-full bg-transparent text-sm border-none focus:ring-0 px-2 outline-none dark:text-white disabled:opacity-60" />
                            @if($isOwner ?? false)
                                <flux:button size="sm" @click="$wire.saveSubtaskValue({{ $subtask['id'] }}, inputValue)" class="!rounded-lg whitespace-nowrap h-7 shadow-sm transition-transform active:scale-95">Save</flux:button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
        
        {{-- Nested Children Container (Outside of flex-1 to guarantee alignment) --}}
        @if((isset($subtask['children']) && count($subtask['children']) > 0) || (($isOwner ?? false) && $level < 5))
            <div class="relative mt-0.5 sm:mt-1">
                {{-- Continuous Vertical Guide Line for this level --}}
                <div class="absolute left-[7px] sm:left-[9px] top-[-8px] bottom-[26px] sm:bottom-[28px] w-[2px] bg-zinc-200 dark:bg-zinc-700/80 z-0"></div>
                
                <div class="pl-5 sm:pl-8 space-y-0.5"
                     data-parent-id="{{ $subtask['id'] }}"
                     x-data="{
                        init() {
                            window.initSubtaskSortable?.(this.$el, $wire, {{ ($isOwner ?? false) ? 'true' : 'false' }});
                        }
                     }"
                >
                    @if(isset($subtask['children']) && count($subtask['children']) > 0)
                        @include('livewire.workspace.partials.subtask-item', ['subtasks' => $subtask['children'], 'level' => $level + 1, 'isOwner' => $isOwner ?? false, 'isAdminOrLeader' => $isAdminOrLeader ?? false, 'workspaceUsers' => $workspaceUsers ?? []])
                    @endif
                    
                    @if(($isOwner ?? false) && $level < 5)
                        <div class="relative py-1" x-data="{ isAdding: false, title: '', isSaving: false }">
                            {{-- Curved Connector for Add button --}}
                            <div class="absolute left-[-15px] sm:left-[-23px] top-[-8px] w-[15px] sm:w-[23px] h-[22px] sm:h-[24px] border-l-[2px] border-b-[2px] border-zinc-200 dark:border-zinc-700/80 rounded-bl-[10px] sm:rounded-bl-[12px] z-0 pointer-events-none"></div>
                            
                            <div x-show="!isAdding" class="opacity-100 {{ $currentLevelHover }} transition-opacity relative z-10">
                                <button type="button" @click="isAdding = true; $nextTick(() => $refs.newSubtaskInput.focus())" class="text-xs font-semibold text-zinc-400 hover:text-indigo-500 dark:text-zinc-500 dark:hover:text-indigo-400 flex items-center gap-1.5 py-1 px-1.5 rounded-lg hover:bg-indigo-50/50 dark:hover:bg-indigo-500/10 transition-colors border border-transparent hover:border-indigo-100 dark:hover:border-indigo-500/20">
                                    <flux:icon.plus class="w-3.5 h-3.5" /> Add sub-task
                                </button>
                            </div>
                            <div x-show="isAdding" class="flex gap-2 items-center relative z-10" x-transition>
                                <input x-ref="newSubtaskInput" x-model="title" x-bind:disabled="isSaving" placeholder="Sub-task title..." class="w-full max-w-xs h-8 text-sm rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 outline-none focus:ring-2 focus:ring-indigo-500/20 dark:text-white transition-all shadow-sm disabled:opacity-50" @keydown.enter="if(!title.trim() || isSaving) return; isSaving = true; $wire.addSubtask({{ $subtask['id'] }}, title).then(() => { isAdding = false; title = ''; }).finally(() => { isSaving = false; })" />
                                <flux:button size="sm" class="!h-8 !px-3 shadow-sm transition-transform active:scale-95" variant="primary" @click="if(!title.trim() || isSaving) return; isSaving = true; $wire.addSubtask({{ $subtask['id'] }}, title).then(() => { isAdding = false; title = ''; }).finally(() => { isSaving = false; })" x-bind:disabled="!title.trim() || isSaving">
                                    <span x-text="isSaving ? 'Saving...' : 'Add'"></span>
                                </flux:button>
                                <flux:button size="sm" class="!h-8 !px-3" variant="ghost" @click="isAdding = false" x-bind:disabled="isSaving">Cancel</flux:button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endforeach
