                @can('view-legacy-managercontrol')
                    <li class="relative pt-[20px] px-[15px] pb-0 m-0">
                        <a href="{{ route('testing.managercontrol.index') }}" data-sidebar-label="Manager Control"
                            :class="collapsed ? 'justify-start pl-[15px] pr-[15px] py-[15px]' : 'justify-start p-[15px]'"
                            class="group flex items-center w-full text-[15px] text-black rounded-xl transition-all duration-200 {{ request()->routeIs('testing.managercontrol.*') ? 'bg-gray-100' : 'bg-gray-50 hover:bg-gray-100' }} whitespace-nowrap">
                            <x-hugeicons-briefcase-01 class="w-5 h-5 shrink-0 transition-colors {{ request()->routeIs('testing.managercontrol.*') ? 'text-green-600' : 'text-gray-400 group-hover:text-gray-600' }}" />
                            <span class="ms-[15px] h-[15px] leading-none flex items-center" :class="collapsed ? 'hidden' : 'inline'">Manager Control</span>
                        </a>
                    </li>
                @endcan
