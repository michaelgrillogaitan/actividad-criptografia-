<?php
// Cierre de una fila del listado de solicitudes: fecha, botón «Abrir» y </tr>.
// Espera $t. Va con include (dentro del foreach). Ver _fila_solicitud_inicio.php.
?>
                                <td class="px-4 py-3 text-slate-500 text-xs whitespace-nowrap">
                                    <?= date('d/m/Y', strtotime($t['creado_en'])) ?><br>
                                    <span class="text-[11px] text-slate-400">
                                        <?= date('H:i', strtotime($t['creado_en'])) ?>
                                        <?= (int)date('H', strtotime($t['creado_en'])) < 12 ? 'a.m.' : 'p.m.' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center" onclick="event.stopPropagation()" onkeydown="event.stopPropagation()">
                                    <button type="button"
                                            onclick="abrirDetalle(JSON.parse(this.closest('tr').dataset.ticket), this.closest('tr'))"
                                            class="bg-slate-100 hover:bg-primary hover:text-white text-slate-600 text-xs font-semibold px-3 py-1.5 rounded-lg transition">
                                        Abrir
                                    </button>
                                </td>
                            </tr>
