
/*
 Created by : Hassan Tafreshi
 Copy right owner : whiteStudio.team
 Desc: This multi-select is designed base on boostrap 5 and used for Easy form builder Wordpress Plugin
 */

 let idOfMenu_efb = "";
let default_val_efb = "Select an option";
let inputSearch_efb;
let ArrSearch_efb = Array.prototype;

/* QA r21 (decision 23): the choices of a list are read from its chosen rows. The answer was the box's text cut at every
   comma, so "Bread, basics" counted as two choices: a visitor who had paid was over the maximum and could not send, and the
   server dropped the choice from an unpaid list. */
const ms_row_efb = (l, id) => document.querySelector(`[data-list="${l.dataset.id}"] [data-row="${id}"]`);
const ms_names_efb = (l) => String(l.dataset.select || '').split('@efb!').map((x) => x.trim() && ms_row_efb(l, x.trim())).filter(Boolean).map((r) => r.dataset.name);
/* The answer as it is sent: each name as the page writes it ("&amp;"), "@efb!" after each; with nothing chosen the box's hint. */
const ms_value_efb = (l) => {
    const t = document.createElement('i'), n = ms_names_efb(l).map((x) => { t.textContent = x; return t.innerHTML; });
    return n.length ? n.join('@efb!') + (l.dataset.no == 1 ? '' : '@efb!') : l.innerHTML;
};
/* Shows these choices (ids) as the chosen ones: an answer restored or filled in from the address. */
const ms_set_efb = (l, ids) => {
    const one = l.dataset.no == 1;
    document.querySelectorAll(`[data-list="${l.dataset.id}"] tr[data-row]`).forEach((r) => {
        const on = ids.includes(r.dataset.row), h = r.querySelector('th');
        r.classList.toggle('border-info', on);
        if (h) h.className = on ? 'bi-check-square text-info efb' : 'efb bi-square efb';
    });
    l.dataset.select = one ? ids[0] || '' : ids.map((x) => `${x} @efb!`).join('');
    l.textContent = ms_names_efb(l).join(',') + (one ? '' : ',');
    ms_aria_efb(l.dataset.id);
};

function returnValueSelectedOfListEfb(dataSetId) {
    const l = document.querySelector(`[data-idset="${dataSetId}"].efb.efblist.inplist`);
    let s = l.dataset.select.split('@efb!');
    s = s.slice(0, (s.length - 1));
    let r = '';
    s.forEach(element => {
        const d = document.querySelector(`.efb.table.${dataSetId}`);
        let v = d.querySelector(`[data-row="${element}"]`);
        r += v.dataset.name + ', ';
    });
    r = r.slice(0, (r.length - 2));
    return r;
}

function returnValueSelectedOfIconEfb(dataSetId) {
    const l = document.querySelector(`[data-idset="${dataSetId}"].efb.efblist.inplist`);
    let r = l.dataset.select;
    const icon = `bi-${bootstrap_icons[r]}`;
    return icon;
}

function onInputEventEFB(e) {
    inputSearch_efb = e;
    var table1 = document.querySelector(`.${e.dataset.id}.table`);
    ArrSearch_efb.forEach.call(table1.tBodies, function (tbody) {
        ArrSearch_efb.forEach.call(tbody.rows, filterTable_efb);
    });
}

function filterTable_efb(row) {
    var text = row.textContent.toLowerCase();
    var val = inputSearch_efb.value.toLowerCase();
    row.style.display = text.indexOf(val) === -1 ? 'none' : '';
}

function FunSearchTableEfb(dataSetId) {
    let inputs = document.querySelector(`[data-id="${dataSetId}"].searchBox`);
    onInputEventEFB(inputs);
}

document.addEventListener("click", (evnt) => {
    const d = evnt.target.dataset.id;
    IsmenuC = (el) => {
        let id = evnt.target.dataset.id;
        while (el.parentNode != null && id != 'wpbody-content' && id != 'sideMenuFEfb' && id != "deleteOption") {
            if (el != null) el = el.parentNode;
            id = el != null && el["id"] != undefined ? el.id : 'no';
        }
        if (el == null || el["id"] == undefined) id = "no";
        return id;
    }
    /* A click that selected a field has just opened that field's settings; this
       click-away handler runs afterwards on the same event and would close it again.
       efbFieldHandled is set by efbSelectFieldEfb, so only clicks that did not land on
       a field (empty canvas, elsewhere in the page) still close the panel. */
    if (document.getElementById('sideBoxEfb') && document.getElementById('sideBoxEfb').classList.contains('show')
        && !evnt.efbFieldHandled
        && evnt.target.id != "efbSetting" && evnt.target.id != "BtnCSideEfb" && !evnt.target.classList.contains('BtnSideEfb') && !evnt.target.classList.contains('wp-toolbar')) {
        let id = IsmenuC(evnt.target);
        if (id == "wpbody-content") sideMenuEfb(0);
    }
    if (evnt.target.classList.contains('efblist')) {
        if (evnt.target.classList.contains('disabled') == true) { return 0; }
        if (idOfMenu_efb != d) {
            if (idOfMenu_efb.length > 1) {
                c_m_efb();
            } else {
                idOfMenu_efb = d;
                a_m_efb();
            }
        } else {
            if (evnt.target.dataset.parent) {
                c_m_efb();
            }
        }
    } else if (evnt.target.tagName == "TD" || evnt.target.tagName == "TH") {
        const e = evnt.target.parentNode;
        // F05: a used-up choice (no place left) cannot be picked.
        if (e.classList.contains('efb-soldout')) return 0;
        if (e.classList.contains('efblist')) {
            default_val_efb = efb_var.text.selectOption;
            let l = document.querySelector(`[data-id="${idOfMenu_efb}"]`);
            if (l.dataset.no == 1) {
                let fc = e.querySelector("TH");
                if (e.dataset.row == l.dataset.select) {
                    l.dataset.select = "";
                    l.innerHTML = default_val_efb;
                    fc.classList.remove("border-info");
                    if (l.dataset.icon == 1) fc.className = "bi-square efb";
                } else {
                    if (l.dataset.select.length > 0) {
                        let x = document.querySelector(`[data-id="${idOfMenu_efb}"] [data-row="${l.dataset.select}"]`);
                        x.classList.remove("border-info");
                        if (l.dataset.icon == 1) x.querySelector("TH").className = "bi-square efb";
                    }
                    l.dataset.select = e.dataset.row;
                    /* A choice name is text: only the icon list of the builder prints an element. */
                    if (l.id === "iconEl") l.innerHTML = `<i class="efb ${e.dataset.name} fs-5"></i>`; else l.textContent = e.dataset.name;
                    if (l.dataset.icon == 1) fc.className = "bi-check-square text-info efb";
                    e.className += " border-info";
                }
                c_m_efb();
            } else {
                setTimeout(() => ms_aria_efb(idOfMenu_efb), 0);
                const r = e.dataset.row;
                let fc = e.querySelector("TH");
                if (l.dataset.select.includes(r)) {
                    l.dataset.select = l.dataset.select.replace(`${r} @efb!`, '');
                    l.textContent = ms_names_efb(l).join(',') + ',';
                    if (l.dataset.icon == 1) fc.className = "bi-square efb";
                    e.className = "efblist";
                    if (l.dataset.select.length < 1) {
                        l.innerHTML = default_val_efb;
                        l.classList.remove("border-success");
                    }
                } else {
                    const s = l.dataset.select.split("@efb!");
                    const max = Number(l.dataset.no); // 0 or nothing: no limit
                    if (!(max > 0) || s.length <= max) {
                        if (l.dataset.icon == 1) fc.className = "bi-check-square text-info efb";
                        l.textContent = (l.dataset.select.length < 1 ? "" : l.textContent) + e.dataset.name + ",";
                        l.dataset.select += `${e.dataset.row} @efb!`;
                        l.classList.remove("border-info");
                        l.classList.add("border-success");
                    }
                }
            }
            let price = 0;
            switch (l.id) {
                case "iconEl":
                    set_icon_valEfb(l);
                    break;
            }
            if ((typeof ajax_object_efm) == 'object') {
                const v = ms_value_efb(l);
                const el_o = l.dataset.select.split(" @efb!");
                const ms_form_id = e.dataset.formid || (l.closest('[data-formid]') ? l.closest('[data-formid]').dataset.formid : '') || (typeof form_ID_emsFormBuilder !== 'undefined' ? form_ID_emsFormBuilder : 0);
                const ms_valj = (typeof get_structure_by_form_id_efb === 'function' && ms_form_id) ? get_structure_by_form_id_efb(ms_form_id) : valj_efb;
                let ob = ms_valj.find(x => x.id_ === l.dataset.vid);
                if (!ob) ob = valj_efb.find(x => x.id_ === l.dataset.vid);
                if (!ob) return;
                let o = [{ id_: l.dataset.vid, name: ob.name, amount: ob.amount, type: ob.type, value: v, session: sessionPub_emsFormBuilder, form_id: ms_form_id }];
                if (ms_valj[0] && ms_valj[0].type == "payment" && l.classList.contains('payefb')) {
                    let ids = "";
                    /* ms_valj first: valueJson_ws is only filled by the change
                       handler in core-efb.js, which a multiselect never goes
                       through - so if this list was the first field the visitor
                       touched, it was still empty and the prices were all lost.
                       ms_valj is this form's own structure, read just above. */
                    const price_rows = (Array.isArray(ms_valj) && ms_valj.length) ? ms_valj : valueJson_ws;
                    for (let el of el_o) {
                        const i = price_rows.findIndex(x => x.id_ == `${el}`);
                        if (i != -1 && price_rows[i].price !== undefined) {
                            price += parseFloat(price_rows[i].price);
                            ids += `${price_rows[i].id_},`;
                        }
                    }
                    if (price > 0) {
                        ids = ids.slice(0, -1);
                        let q = { price: price, ids: ids };
                        Object.assign(o[0], q);
                    }
                }
                const _find_sb = typeof get_row_sendback_by_id_efb_v4 === 'function' ? get_row_sendback_by_id_efb_v4(l.dataset.vid, ms_form_id) : get_row_sendback_by_id_efb(l.dataset.vid);
                indx = _find_sb;
                if (indx == -1) {
                    sendBack_emsFormBuilder_pub.push(o[0]);
                } else {
                    if (v.trim() != efb_var.text.selectOption.trim()) {
                        sendBack_emsFormBuilder_pub[indx].value = v;
                        if (!sendBack_emsFormBuilder_pub[indx].form_id) sendBack_emsFormBuilder_pub[indx].form_id = ms_form_id;
                        if (ms_valj[0] && ms_valj[0].type == "payment" && l.classList.contains('payefb')) {
                            sendBack_emsFormBuilder_pub[indx].price = price;
                            sendBack_emsFormBuilder_pub[indx].ids = o[0].ids;
                        }
                    } else {
                        sendBack_emsFormBuilder_pub.splice(indx, 1);
                    }
                }
                /* ms_form_id, not nothing: get_structure_by_form_id_efb() looks the form up
                   by id and reads .form_structer straight off the result, so an
                   undefined id threw there and the running total was left stale. */
                if (ms_valj[0] && ms_valj[0].type == "payment" && l.classList.contains('payefb')) fun_total_pay_efb(ms_form_id);
                localStorage.setItem('sendback', JSON.stringify(sendBack_emsFormBuilder_pub));
                if (typeof sendback_state_handler_efb_v4 === 'function') {
                    const has_value = v.trim() != efb_var.text.selectOption.trim() && l.dataset.select.length > 0;
                    sendback_state_handler_efb_v4(l.dataset.vid, has_value, 0, ms_form_id);
                }
                if (typeof updateStepButtonState_efb === 'function') {
                    updateStepButtonState_efb(Number(ms_form_id));
                }
                if (typeof efb_logic_after_store_efb === 'function') efb_logic_after_store_efb(Number(ms_form_id), 'multiselect');
                const pl = l.id.split('_');
                const idm = pl[0] + '_-message';
                const msgEl = document.getElementById(idm);
                if (el_o.length > 1) {
                    if(msgEl){ msgEl.innerHTML = ""; msgEl.style.display = 'none'; }
                    if (l.classList.contains('border-danger')) l.classList.remove('border-danger');
                } else {
                    if (l.classList.contains('border-danger')) {
                    }
                }
            }
        } else {
            if (idOfMenu_efb.length > 1) {
                c_m_efb();
            }
        }
    } else if (idOfMenu_efb != "") {
        c_m_efb();
    }
});

const c_m_efb = () => {
    let m = document.querySelector(`[data-list="${idOfMenu_efb}"]`);
    if (m) m.classList.add("d-none");
    ms_aria_efb(idOfMenu_efb);
    idOfMenu_efb = "";
}

/* QA2-004: the list is a button + listbox for assistive technology and the keyboard: Enter / Space / ArrowDown open it,
   the arrows move between the choices, Enter / Space choose, Escape and Tab close it (focus back on the button). */
const ms_rows_efb = (menu) => Array.from(document.querySelectorAll(`[data-list="${menu}"] tr[data-row]`)).filter((r) => r.offsetParent && !r.classList.contains('efb-soldout'));
const ms_aria_efb = (menu) => {
    const l = menu ? document.querySelector(`.efblist.inplist[data-id="${menu}"]`) : null, m = menu ? document.querySelector(`[data-list="${menu}"]`) : null;
    if (!l || !m) return;
    l.setAttribute('aria-expanded', m.classList.contains('d-none') ? 'false' : 'true');
    const sel = String(l.dataset.select || '');
    m.querySelectorAll('tr[data-row]').forEach((r) => r.setAttribute('aria-selected', sel.indexOf(r.dataset.row + ' @efb!') !== -1 || sel === r.dataset.row ? 'true' : 'false'));
};
document.addEventListener('keydown', (e) => {
    const t = e.target;
    if (!t || !t.classList || !t.classList.contains('efblist')) return;
    const k = e.key;
    if (t.classList.contains('inplist')) {
        if (k === 'Enter' || k === ' ' || k === 'ArrowDown') {
            e.preventDefault();
            if (idOfMenu_efb !== t.dataset.id) t.click();
            const r = ms_rows_efb(t.dataset.id)[0];
            if (r) r.focus();
        } else if (k === 'Escape' && idOfMenu_efb) c_m_efb();
        return;
    }
    if (t.tagName !== 'TR' || !t.dataset.row) return;
    const menu = idOfMenu_efb, l = document.querySelector(`.efblist.inplist[data-id="${menu}"]`), rows = ms_rows_efb(menu), i = rows.indexOf(t);
    if (k === 'ArrowDown' || k === 'ArrowUp') { e.preventDefault(); const n = rows[i + (k === 'ArrowDown' ? 1 : -1)]; if (n) n.focus(); }
    else if (k === 'Enter' || k === ' ') { e.preventDefault(); const td = t.querySelector('td'); if (td) td.click(); ms_aria_efb(menu); if (idOfMenu_efb !== menu && l) l.focus(); }
    else if (k === 'Escape' || k === 'Tab') { if (k === 'Escape') e.preventDefault(); c_m_efb(); if (l) l.focus(); }
});

const a_m_efb = () => {
    let m = document.querySelector(`[data-list="${idOfMenu_efb}"]`);
    const n = idOfMenu_efb.indexOf('menu-') != -1 ? idOfMenu_efb.slice(5) : idOfMenu_efb;
    let el = n != idOfMenu_efb ? document.getElementById(n + "_options") : m;
    let width = el.offsetWidth;
    if (width == 0) {
        el = el.parentNode;
        width = el.offsetWidth;
    }
    m.style.width = width + "px";
    if (m) m.classList.remove("d-none");
    ms_aria_efb(idOfMenu_efb);
}

const set_icon_valEfb = (el) => {
    let di = '';
    const idset = el.dataset.idset.includes("step-") ? el.dataset.idset.slice(5) : el.dataset.idset;
    const indx = idset != "button_group_" ? valj_efb.findIndex(x => x.id_ == idset) : 0;
    let icon = "";
    if (el.dataset.side == "undefined" || el.dataset.side == "") {
        di = indx != 0 ? `${valj_efb[indx].id_}_icon` : 'button_group_icon';
        const k = isNumericEfb(idset) ? 'step-' + idset : idset;
        icon = valj_efb[indx].icon = returnValueSelectedOfIconEfb(k);
    } else if (el.dataset.side == "DoneIconEfb") {
        icon = valj_efb[0].thank_you_message.icon = returnValueSelectedOfIconEfb(idset);
    } else {
        const i = returnValueSelectedOfIconEfb(idset);
        icon = i;
        di = el.dataset.side.includes("Next") ? `button_group_Next_icon` : `button_group_Previous_icon`;
        el.dataset.side.includes("Next") ? valj_efb[0].button_Next_icon = i : valj_efb[0].button_Previous_icon = i;
    }
    if (di != '') {
        const r = iconChangerEfb(document.getElementById(`${di}`).className, icon);
        document.getElementById(di).className = r;
        if (r.includes('bi-') == false && icon != "bi-undefined") {
            document.getElementById(di).classList.add(icon);
            document.getElementById(di).classList.remove('d-none');
        } else if (r.includes('bi-') == true && icon == "bi-undefined") {
            document.getElementById(di).classList.add('d-none');
        } else if (r.includes('bi-') == true && icon != "bi-undefined") {
            document.getElementById(di).classList.remove('d-none');
        }
    }
}
