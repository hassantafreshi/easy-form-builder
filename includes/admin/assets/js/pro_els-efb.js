/* Reverse-geocoded addresses come from a third-party service; Leaflet
   renders a string popup as HTML, so hand it a text node instead. */
function efb_popup_text_efb(text) {
  const el = document.createElement('span');
  el.textContent = text == null ? '' : String(text);
  return el;
}
async function fetch_json_from_url_efb(url) {
  let r = { s: false, r: "false" };
  try {
    const response = await fetch(url);
    if (!response.ok) {
      throw new Error(`HTTP error! status: ${response.status}`);
    }
    const data = await response.json();
    r.s = true;
    r.r = data;
  } catch (error) {
    r.r = error.message;
  }
  return r;
}

let marker_maps_efb;
maps_el_pro_efb =(previewSate, pos , rndm,iVJ)=>{
    return `
    <div class="efb  ${previewSate == true ? pos[3] : `col-md-12`} col-sm-12 "  id='${rndm}-f'>
      ${previewSate == true && valj_efb[iVJ].mark != 0 ? `<div id="floating-panel" class="efb "><input id="delete-markers_maps_efb-efb" class="efb  btn btn-danger" type="button" value="${efb_var.text.deletemarkers}" /></div>` : '<!--notPreview-->'}
        <div id="${rndm}-map" data-type="maps" class="efb  maps-efb emsFormBuilder_v ${valj_efb[iVJ].el_height}  ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''} " data-id="${rndm}-el" data-name='maps' ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""}>
      </div>
    `
 }

 dadfile_el_pro_efb =(previewSate , rndm,iVJ)=>{
  const corner = valj_efb[iVJ].hasOwnProperty('corner') ? valj_efb[iVJ].corner: 'rounded-3'
  let disabled =  valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==true? 'disabled' : ''
    return `<div class="efb  mb-3" id="uploadFilePreEfb">
                <label for="${rndm}_" class="efb  form-label">
                    <div class="efb  dadFile-efb py-0 ${disabled} ${valj_efb[iVJ].el_height} ${corner}   ${valj_efb[iVJ].el_border_color} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" id="${rndm}_box"  ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""} ${disabled}>
                    ${ui_dadfile_efb(iVJ, previewSate)}
                    </div>
                </label>
            </div>`;
}
esign_el_pro_efb =(previewSate, pos , rndm,iVJ,desc)=>{
    const corner = valj_efb[iVJ].hasOwnProperty('corner') ? valj_efb[iVJ].corner: 'rounded-3'
    let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : ''
    // F10-E: the tabs and the name box of a signature that may be typed (layout-builder-efb.js); nothing for draw-only.
    let sigParts = typeof efbLayoutSigParts === 'function' ? efbLayoutSigParts(valj_efb[iVJ], previewSate != true) : ['', '', ''];
    // F10 phase 2: a drawing board (esign_board) gets the Drawing Board add-on's toolbar instead (draw only).
    if (valj_efb[iVJ].esign_board === '1' && typeof efbDrawParts === 'function') sigParts = efbDrawParts(valj_efb[iVJ], previewSate != true);
    return `<div class="efb  ${pos[3]} col-sm-12" id ="${rndm}-f">
    ${sigParts[0]}<canvas class="efb  sign-efb bg-white ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].el_border_color} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-code="${rndm}"  data-id="${rndm}-el" id="${rndm}_"  ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""}${sigParts[1]} >
        ${efb_var.text.updateUrbrowser}
    </canvas>${sigParts[2]}
   ${previewSate == true ? `<input type="hidden" data-type="esign" data-vid='${rndm}' class="efb  emsFormBuilder_v ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}" id="${rndm}-sig-data" value="Data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==">` : ``}
    <div class="efb  mx-1">${desc}</div>
    <div class="efb  mb-3"><button type="button" class="efb  btn ${corner} ${valj_efb[iVJ].button_color} efb-btn-lg mt-1 fs-6 ${disabled}" id="${rndm}_b" onclick="fun_clear_esign_efb('${rndm}')">  <i class="efb  ${valj_efb[iVJ].icon} mx-2 ${valj_efb[iVJ].icon_color != "default" ? valj_efb[iVJ].icon_color : ''} " id="${rndm}_icon"></i><span id="${rndm}_button_single_text" class="efb  ${valj_efb[iVJ].icon_color} efb " ${disabled}>${efb_esc_efb(valj_efb[iVJ].button_single_text)}</span></button></div>
      `;
}
rating_el_pro_efb =(previewSate,pos, rndm,iVJ)=>{
  let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : ''
    return ` <div class="efb  ${pos[3]} col-sm-12" id ="${rndm}-f">
      <div class="efb  star-efb d-flex justify-content-center ${disabled} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}"  ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""}>
                        <input type="radio" id="${rndm}-star5" data-vid='${rndm}' data-type="rating" class="efb "   data-star='star'  name="${rndm}-star-efb" value="5" data-name="star"  data-id="${rndm}-el" ${previewSate != true ? 'disabled' : ''}  ${disabled}>
                        <label id="${rndm}_star5" for="${rndm}-star5"  ${previewSate == true && disabled==false ? `onclick="fun_get_rating_efb('${rndm}',5)"` : ''} title="5stars" class="efb  ${valj_efb[iVJ].el_height} star ${disabled}">5 ${efb_var.text.stars}</label>
                        <input type="radio" id="${rndm}-star4" data-vid='${rndm}' data-type="rating" class="efb "  data-star='star' name="${rndm}-star-efb" value="4" data-name="star"  data-id="${rndm}-el" ${previewSate != true ? 'disabled' : ''}  ${disabled}>
                        <label id="${rndm}_star4"  for="${rndm}-star4" ${previewSate == true  && disabled==false ? `onclick="fun_get_rating_efb('${rndm}',4)"` : ''} title="4stars" class="efb  ${valj_efb[iVJ].el_height} star ${disabled}">4 ${efb_var.text.stars}</label>
                        <input type="radio" id="${rndm}-star3" data-vid='${rndm}' data-type="rating" class="efb "  data-star='star' name="${rndm}-star-efb" data-name="star" value="3"  data-id="${rndm}-el" ${previewSate != true ? 'disabled' : ''}  ${disabled}>
                        <label id="${rndm}_star3" for="${rndm}-star3"  ${previewSate == true  && disabled==false ? `onclick="fun_get_rating_efb('${rndm}',3)"` : ''} title="3stars" class="efb  ${valj_efb[iVJ].el_height} star ${disabled}">3 ${efb_var.text.stars}</label>
                        <input type="radio" id="${rndm}-star2" data-vid='${rndm}' data-type="rating" class="efb "  data-star='star' data-name="star" name="${rndm}-star-efb" value="2"  data-id="${rndm}-el" ${previewSate != true ? 'disabled' : ''}  ${disabled}>
                        <label id="${rndm}_star2" for="${rndm}-star2" ${previewSate == true  && disabled==false ? `onclick="fun_get_rating_efb('${rndm}',2)"` : ''} title="2stars" class="efb  ${valj_efb[iVJ].el_height} star ${disabled}">2 ${efb_var.text.stars}</label>
                        <input type="radio" id="${rndm}-star1" data-vid='${rndm}' data-type="rating" class="efb " data-star='star' data-name="star" name="${rndm}-star-efb" value="1"  data-id="${rndm}-el" ${previewSate != true ? 'disabled' : ''}  ${disabled}>
                        <label id="${rndm}_star1" for="${rndm}-star1" ${previewSate == true && disabled==false ? `onclick="fun_get_rating_efb('${rndm}',1)"` : ''} title="1star" class="efb   ${valj_efb[iVJ].el_height} star ${disabled}">1 ${efb_var.text.star}</label>
      </div>
      <input type="hidden" data-vid="${rndm}" data-type="rating" class="efb emsFormBuilder_v ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}" id="${rndm}-stared" >`
}
pointer10_el_pro_efb = (previewSate, classes,iVJ)=>{
  let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : ''
  previewSate = previewSate != true ? 'disabled' : '';
  return ` <div class="efb  NPS flex-row  justify-content-right efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${valj_efb[iVJ].id_}" id="${valj_efb[iVJ].id_}"  ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""} >
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="0"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)">0</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="1"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 1</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="2"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 2</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="3"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 3</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="4"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 4</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="5"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 5</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="6"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 6</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="7"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 7</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="8"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)"> 8</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="9"  data-id="${valj_efb[iVJ].id_}"  onclick="fun_nps_rating(this)">9</div>
  <div class="efb emsFormBuilder_v rating  btn btn-outline-secondary mx-1 mb-1 ${previewSate} ${disabled}"  data-point="10"  data-id="${valj_efb[iVJ].id_}" onclick="fun_nps_rating(this)">10</div>
  <input type="hidden" data-vid="${valj_efb[iVJ].id_}" data-type="rating"  id="${valj_efb[iVJ].id_}-nps-rating" >
  </div> `
}
pointer5_el_pro_efb = (previewSate, classes,iVJ)=>{
  let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : ''
  previewSate = previewSate != true ? 'disabled' : '';
  return `   <div class="efb d-flex justify-content-right efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${valj_efb[iVJ].id_}" id="${valj_efb[iVJ].id_}"  ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""}>
  <div class="efb btn btn-secondary emsFormBuilder_v  text-white mx-1 ${previewSate} ${disabled}" data-point="1" data-id="${valj_efb[iVJ].id_}" onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
  <div class="efb btn btn-secondary emsFormBuilder_v  text-white mx-1 ${previewSate} ${disabled}" data-point="2" data-id="${valj_efb[iVJ].id_}" onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
  <div class="efb btn btn-secondary emsFormBuilder_v  text-white mx-1 ${previewSate} ${disabled}" data-point="3" data-id="${valj_efb[iVJ].id_}" onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
  <div class="efb btn btn-secondary emsFormBuilder_v  text-white mx-1 ${previewSate} ${disabled}" data-point="4" data-id="${valj_efb[iVJ].id_}" onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
  <div class="efb btn btn-secondary emsFormBuilder_v  text-white mx-1 ${previewSate} ${disabled}" data-point="5" data-id="${valj_efb[iVJ].id_}" onclick="fun_point_rating(this)"> <i class="efb bi-star-fill"></i></div>
  <input type="hidden" data-vid="${valj_efb[iVJ].id_}" data-type="rating" id="${valj_efb[iVJ].id_}-point-rating">
  </div> `
}
smartcr_el_pro_efb = (previewSate, classes,iVJ)=>{
  return `<h3> Smart</h3> `
}
countryList_el_pro_efb = ( rndm,rndm_1,op_3,op_4,editState)=>{
    let optn ='<!--countreies-->'
    if (editState != false) {
        const optns_obj = valj_efb.filter(obj => { return obj.parent === rndm })
        const indx_parent = valj_efb.findIndex(x => x.id_ == rndm);
        for (const i of optns_obj) {
          let value = efb_esc_efb(i.value);
          if (i.hasOwnProperty('stylish')) {
            if (i.stylish == '2') {
              value = efb_esc_efb(i.l)
            }else if(i.stylish == '3'){
              value = efb_esc_efb(i.n)
            }
          }
          optn += `<option value="${value}" id="${efb_esc_efb(i.id_)}" data-iso="${efb_esc_efb(i.id_op)}" data-id="${efb_esc_efb(i.id_)}" data-op="${efb_esc_efb(i.id_)}" class="efb ${valj_efb[indx_parent].el_text_color} emsFormBuilder_v efb"  ${valj_efb[indx_parent].value==i.id_ ||( i.hasOwnProperty('id_old') && valj_efb[indx_parent].value==i.id_old) ? "selected" :''}>${value}</option>`
        }
      } else {
        if (typeof counstries_list_efb  != 'object') {
          optn = `
            <option value="${efb_var.text.newOption} 1" id="${rndm_1}" data-vid='${rndm}' data-id="${op_3}" data-op="${op_3}" class="efb text-dark efb" >${efb_var.text.newOption} 1</option>
            <option value="${efb_var.text.newOption} 2" id="${rndm_1}" data-vid='${rndm}' data-id="${op_4}" data-op="${op_4}" class="efb text-dark efb" >${efb_var.text.newOption} 2</option>
           `
          optionElpush_efb(rndm, `${efb_var.text.newOption} 1`, rndm_1, op_3 ,'select');
          optionElpush_efb(rndm, `${efb_var.text.newOption} 2`, rndm_1, op_4 ,'select');
        } else {
          let optn = '<!-- list of counries -->'
          let count =0;
          counstries_list_efb.sort((a, b) => a.n.localeCompare(b.n));
          for (let i of counstries_list_efb) {
            count+=1;
            let id = rndm_1 +count
            const op_id = i.s2.toLowerCase();
            optn += `<option value="${efb_esc_efb(i.n)} (${efb_esc_efb(i.l)})" id="${id}" data-vid='${rndm}' data-id="${op_id}" data-op="${op_id}" class="efb text-dark efb fs-6" >${i.n} (${efb_esc_efb(i.l)})</option>`
            optionElpush_efb(rndm, `${i.n} (${i.l})`, id, op_id ,'select');
          }
        }
      }
      return optn;
}
statePrevion_el_pro_efb = (rndm,rndm_1,temp,op_4,editState,autofilled)=>{
    let optn ='<!--states-->'
    const optns_obj = valj_efb.filter(obj => { return obj.parent === rndm })
    const indx_parent = valj_efb.findIndex(x => x.id_ == rndm);
    const iso_con = valj_efb[indx_parent].country;
    check_autofilled =(id , i ,iso_con)=>{
      let value = i.value;
      let s2 = i.s2;
      let row= sendBack_emsFormBuilder_pub.findIndex(r=>r.id_==rndm);
      const row_value = sendBack_emsFormBuilder_pub[row].value.replace(/\s/g, '');
      value = value.replace(/\s/g, '');
      let re =false;
      if(row_value==value){
        re=true;
        sendBack_emsFormBuilder_pub[row].hasOwnProperty('statePrev_') ? sendBack_emsFormBuilder_pub[row].statePrev_=s2 : Object.assign(sendBack_emsFormBuilder_pub[row], {statePrev_: s2})
        sendBack_emsFormBuilder_pub[row].hasOwnProperty('cont_') ? sendBack_emsFormBuilder_pub[row].cont_=iso_con : Object.assign(sendBack_emsFormBuilder_pub[row], {cont_: iso_con})
        if(sendBack_emsFormBuilder_pub[row].type=='cityList'){
          sendBack_emsFormBuilder_pub[row].hasOwnProperty('city_') ? sendBack_emsFormBuilder_pub[row].city_=s2 : Object.assign(sendBack_emsFormBuilder_pub[row], {city_: s2})
        }
      }
      return re
    }
    if (editState != false) {
        for (const i of optns_obj) {
          let value = efb_esc_efb(i.value);
          if (i.hasOwnProperty('stylish')) {
            if (i.stylish == '2') {
              value = efb_esc_efb(i.l)
            }else if(i.stylish == '3'){
              value = efb_esc_efb(i.n)
            }
          }
          let autofill_check='' ;
          if(autofilled==true){
            autofill_check=check_autofilled(i.id_,i,iso_con);
           }
          const selected = valj_efb[indx_parent].value==i.id_ || ( i.hasOwnProperty('id_old') && valj_efb[indx_parent].value==i.id_old) || (autofill_check ) ? "selected" :''
          optn += `<option id="${efb_esc_efb(i.id_)}" value="${value}" data-iso="${efb_esc_efb(i.s2)}" data-isoc='${efb_esc_efb(iso_con)}'  data-id="${efb_esc_efb(i.id_)}" data-op="${efb_esc_efb(i.id_)}" class="efb ${valj_efb[indx_parent].el_text_color} emsFormBuilder_v efb" ${selected}>${value}</option>`
        }
      } else {
          state_local=optns_obj;
          state_local.sort();
          let optn = '<!-- list of states -->'
          let count =0;
          for (let i = 0; i < state_local.length; i++) {
            count+=1;
            let id = rndm_1 +count
            optn += `<option id="${id}" value="${efb_esc_efb(state_local[i])} 1" data-iso="${efb_esc_efb(i.s2)}"  data-isoc='${efb_esc_efb(iso_con)}'  data-vid='${rndm}' data-id="${efb_esc_efb(state_local[i])}" data-op="${efb_esc_efb(state_local[i])}" class="efb text-dark efb" ${valj_efb[indx_parent].value==i.id_ || valj_efb[indx_parent].value==i.id_old ? "selected" :''}>${efb_esc_efb(state_local[i])}</option>`
            if(temp!=true) optionElpush_efb(rndm, state_local[i], id, state_local[i] ,'select');
          }
      }
      return optn;
}
cityList_el_pro_efb = (rndm,rndm_1,temp,op_4,editState)=>{
    let optn ='<!--states-->'
    const optns_obj = valj_efb.filter(obj => { return obj.parent === rndm })
        const indx_parent = valj_efb.findIndex(x => x.id_ == rndm);
        const stylish = valj_efb[indx_parent].hasOwnProperty('stylish') ? valj_efb[indx_parent].stylish : '1';
    if (editState != false) {
        for (const i of optns_obj) {
          let value = efb_esc_efb(i.value);
      if (i.hasOwnProperty('stylish')) {
            if (stylish == '2') {
              value = efb_esc_efb(i.l)
            }else if(stylish == '3'){
              value = efb_esc_efb(i.n)
            }
          }
          optn += `<option value="${value}" data-iso="${efb_esc_efb(i.id_)}" id="${efb_esc_efb(i.id_)}" data-id="${efb_esc_efb(i.id_)}"  data-iso='${efb_esc_efb(valj_efb[indx_parent].country)}' data-statepov='${efb_esc_efb(valj_efb[indx_parent].statePov)}' data-op="${efb_esc_efb(i.id_)}" class="efb ${valj_efb[indx_parent].el_text_color} emsFormBuilder_v efb" ${valj_efb[indx_parent].value==i.id_ || ( i.hasOwnProperty('id_old') && valj_efb[indx_parent].value==i.id_old) ? "selected" :''}>${value}</option>`
        }
      } else {
          state_local=optns_obj;
          state_local.sort();
          let optn = '<!-- list of states -->'
          let count =0;
          for (let i = 0; i < state_local.length; i++) {
            count+=1;
            let id = rndm_1 +count
            optn += `<option value="${efb_esc_efb(state_local[i])} 1" data-iso="${efb_esc_efb(i.id_)}" id="${id}" data-iso='${efb_esc_efb(valj_efb[indx_parent].country)}' data-statepov='${efb_esc_efb(valj_efb[indx_parent].statePov)}' data-vid='${rndm}' data-id="${efb_esc_efb(state_local[i])}" data-op="${efb_esc_efb(state_local[i])}" class="efb text-dark efb" ${valj_efb[indx_parent].value==i.id_ || valj_efb[indx_parent].value==i.id_old ? "selected" :''}>${efb_esc_efb(state_local[i])}</option>`
            if(temp!=true) optionElpush_efb(rndm, state_local[i], id, state_local[i] ,'select');
          }
        }
      return optn;
}
headning_el_pro_efb = (rndm,pos,iVJ)=>{
    return ` <div class="efb px-0 mx-0  ${pos[0]} col-sm-12"  id='${rndm}-f'>
    <p  id="${rndm}_"  class="efb  px-0  emsFormBuilder_v  ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].el_text_size}   efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-vid='${rndm}' data-id="${rndm}-el" >${efb_esc_efb(valj_efb[iVJ].value)}</p>
    </div>`
}
link_el_pro_efb = (previewSate,pos, rndm,iVJ)=>{
    return`<div class="efb ${pos[0]} px-0 mx-0   col-sm-12"  id='${rndm}-f'>
    <a  id="${rndm}_"  target="_blank" class="efb  px-0 btn underline emsFormBuilder_v ${previewSate != true ? 'disabled' : ''}  ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].el_text_size} efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-vid='${rndm}' data-id="${rndm}-el" href="${efb_esc_efb(valj_efb[iVJ].href)}">${efb_esc_efb(valj_efb[iVJ].value)}</a>
    </div>`
}
yesNi_el_pro_efb = (previewSate,pos, rndm,iVJ)=>{
  const corner = valj_efb[iVJ].hasOwnProperty('corner') ? valj_efb[iVJ].corner: 'rounded-3';
  let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : ''
    return `<div class="efb ${pos[3]} col-sm-12 efb  ${disabled} efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}"  id='${rndm}-f'  ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""}>
    <div class="efb  efb-yesno-group btn-group  btn-group-toggle w-100  col-md-12 col-sm-12 border border-0 ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}" data-toggle="buttons" data-id="${rndm}-id" id="${rndm}_yn" role="group" data-yesno-kit="default" aria-required="${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'true' : 'false'}">
    <label for="${rndm}_1" data-lid="${rndm}" data-value="${efb_esc_efb(valj_efb[iVJ].button_1_text)}" onclick="yesNoGetEFB(this.dataset.value, '${rndm}' ,'${rndm}_b_1')" class="efb  btn ${valj_efb[iVJ].button_color} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].el_height} ${corner} yesno-efb left-efb  ${disabled} ${previewSate != true ? 'disabled' : ''}" id="${rndm}_b_1">
      <input type="radio" name="${rndm}" data-type="switch" class="efb opButtonEfb elEdit emsFormBuilder_v efb" data-vid='${rndm}' data-id="${rndm}-id" id="${rndm}_1" value="${efb_esc_efb(valj_efb[iVJ].button_1_text)}"><span id="${rndm}_1_lab">${efb_esc_efb(valj_efb[iVJ].button_1_text)}</span></label>
    <span class="efb border-right border border-light efb"></span>
    <label for="${rndm}_2" data-lid="${rndm}" data-value="${efb_esc_efb(valj_efb[iVJ].button_2_text)}" onclick="yesNoGetEFB(this.dataset.value ,'${rndm}','${rndm}_b_2')" class="efb  btn ${valj_efb[iVJ].button_color} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].el_height} ${corner} yesno-efb right-efb  ${disabled} ${previewSate != true ? 'disabled' : ''}" id="${rndm}_b_2">
      <input type="radio" name="${rndm}" data-type="switch" class="efb opButtonEfb elEdit emsFormBuilder_v efb" data-vid='${rndm}' data-id="${rndm}-id" id="${rndm}_2" value="${efb_esc_efb(valj_efb[iVJ].button_2_text)}"> <span id="${rndm}_2_lab">${efb_esc_efb(valj_efb[iVJ].button_2_text)}</span></label>
    </div>`
}
html_el_pro_efb = (previewSate, rndm,iVJ)=>{
    let ui ='';
    if (valj_efb[iVJ].value.length < 1) {
        ui = `
        <div class="efb col-sm-12 efb"  id='${rndm}-f' data-id="${rndm}-el" data-tag="htmlCode">
            <div class="efb boxHtml-efb sign-efb efb" id="${rndm}_html">
            <div class="efb noCode-efb m-5 text-center efb" id="${rndm}_noCode">
              ${efb_var.text.noCodeAddedYet} <button type="button" class="efb BtnSideEfb btn efb btn-edit efb btn-sm" id="settingElEFb"
              data-id="${rndm}-id" data-bs-toggle="tooltip" title="${efb_var.text.edit}"
              onclick="show_setting_window_efb('${rndm}-id')">
              <div class="icon-container efb"><i class="efb   bi-gear-wide-connected text-success" id="efbSetting"></i></div></button>${efb_var.text.andAddingHtmlCode}
          </div></div></div>`;
      } else {
        // The panel keeps " as @! and a line break as @efb@nq# until the form is saved.
        ui = efb_html_code_efb(valj_efb[iVJ].value) + "<!--endhtml first -->";
        ui = `<div ${previewSate == false ? `class="efb bg-light" id="${rndm}_html" ` : ''}> ${ui} </div>`;
      }
      return ui;
}
function ui_dadfile_efb(indx, previewSate,form_id) {
  let valj_efb_
  if (form_id){
    valj_efb_ = get_structure_by_form_id_efb(form_id);
  }else{
   valj_efb_ = valj_efb;
  }
  let n = valj_efb_[indx].file ?? 'Zip';
  n = efb_var.text[n];
  if(valj_efb_[indx].file=='customize'){
    n = efb_esc_efb(valj_efb_[indx].file_ctype);
  }
  let types = ""
  let disabled =  valj_efb_[indx].hasOwnProperty('disabled') &&  valj_efb_[indx].disabled==true? 'disabled' : ''
  filetype_efb={'image':'image/png, image/jpeg, image/jpg, image/gif, image/heic',
  'media':'audio/mpeg, audio/wav, audio/ogg, video/mp4, video/webm, video/x-matroska, video/avi, video/mpeg , video/mpg, audio/mpg, video/mov, video/quicktime',
  'document':'.xlsx,.xls,.doc,.docx,.ppt, pptx,.pptm,.txt,.pdf,.dotx,.rtf,.odt,.ods,.odp,application/pdf,  text/plain, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/vnd.ms-excel, application/vnd.ms-powerpoint, application/vnd.openxmlformats-officedocument.presentationml.presentation, application/vnd.ms-powerpoint.presentation.macroEnabled.12, application/vnd.openxmlformats-officedocument.wordprocessingml.template,application/vnd.oasis.opendocument.spreadsheet, application/vnd.oasis.opendocument.presentation, application/vnd.oasis.opendocument.text',
  'zip':'.zip, application/zip, application/octet-stream, application/x-zip-compressed, multipart/x-zip, rar, application/x-rar-compressed, application/x-rar, application/rar, application/x-compressed, .rar, .zip, .7z, .tar, .gz, .gzip, .tgz, .tar.gz, .tar.gzip, .tar.z, .tar.Z, .tar.bz2, .tar.bz, .tar.bzip2, .tar.bzip, .tbz2, .tbz, .bz2, .bz, .bzip2, .bzip, .tz2, .tz, .z, .war, .jar, .ear, .sar, .rar, .zip, .7z, .tar, .gz, .gzip, .tgz, .tar.gz, .tar.gzip, .tar.z, .tar.Z, .tar.bz2, .tar.bz, .tar.bzip2, .tar.bzip, .tbz2, .tbz, .bz2, .bz, .bzip2, .bzip, .tz2, .tz, .z, .war, .jar, .ear, .sar',
  'allformat':'image/png, image/jpeg, image/jpg, image/gif, image/heic, audio/mpeg, audio/wav, audio/ogg, video/mp4, video/webm, video/x-matroska, video/avi, video/mpeg, video/mpg, audio/mpg, video/mov, video/quicktime, .xlsx,.xls,.doc,.docx,.ppt, pptx,.pptm,.txt,.pdf,.dotx,.rtf,.odt,.ods,.odp,application/pdf, text/plain, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/vnd.ms-excel, application/vnd.ms-powerpoint, application/vnd.openxmlformats-officedocument.presentationml.presentation, application/vnd.ms-powerpoint.presentation.macroEnabled.12, application/vnd.openxmlformats-officedocument.wordprocessingml.template,application/vnd.oasis.opendocument.spreadsheet, application/vnd.oasis.opendocument.presentation, application/vnd.oasis.opendocument.text, .zip, application/zip, application/octet-stream, application/x-zip-compressed, multipart/x-zip, rar, application/x-rar-compressed, application/x-rar, application/rar, application/x-compressed, .rar, .zip, .7z, .tar, .gz, .gzip, .tgz, .tar.gz, .tar.gzip, .tar.z, .tar.Z, .tar.bz2, .tar.bz, .tar.bzip2, .tar.bzip, .tbz2, .tbz, .bz2, .bz, .bzip2, .bzip, .tz2, .tz, .z, .war, .jar, .ear, .sar, .rar, .zip, .7z, .tar, .gz, .gzip, .tgz, .tar.gz, .tar.gzip, .tar.z, .tar.Z, .tar.bz2, .tar.bz, .tar.bzip2, .tar.bzip, .tbz2, .tbz, .bz2, .bz, .bzip2, .bzip, .tz2, .tz, .z, .war, .jar, .ear, .sar, .heic, image/heic, video/mov, .mov, video/quicktime, video/quicktime',
  'customize':efb_esc_efb(valj_efb_[indx].file_ctype)
    }
  return `<div class="efb icon efb"><i class="efb  fs-3 ${valj_efb_[indx].icon} ${valj_efb_[indx].icon_color}" id="${valj_efb_[indx].id_}_icon"></i></div>
  <h6 id="${valj_efb_[indx].id_}_txt" class="efb text-center m-1 fs-6">${efb_var.text.dragAndDropA} ${n} </h6> <span class="efb fs-7">${efb_var.text.or}</span>
  <div class="efb  btn ${valj_efb_[indx].button_color} efb-btn-lg fs-6" id="${valj_efb_[indx].id_}_b" ${disabled}>
      <i class="efb  bi-upload mx-2 fs-6"></i>${efb_var.text.browseFile}
  </div>
 <input type="file" hidden="" accept="${filetype_efb[valj_efb_[indx].value]}" data-type="dadfile" data-vid='${valj_efb_[indx].id_}' data-ID='${valj_efb_[indx].id_}' class="efb  emsFormBuilder_v   ${valj_efb_[indx].required == 1 || valj_efb_[indx].required == true ? 'required' : ''}" id="${valj_efb_[indx].id_}_" data-id="${valj_efb_[indx].id_}-el" ${previewSate != true ? 'disabled' : ''} ${disabled}${typeof EFBUpload !== 'undefined' ? EFBUpload.attrs(valj_efb_[indx]) : ''}>`
}
function viewfileEfb(id, indx ,filed,form_id) {
  const valj_efb = get_structure_by_form_id_efb(form_id);
  indx = valj_efb.findIndex((x) => x.id_ === id); // rows move (a country brings its states): the id finds the field
    if(filed==undefined) {
      document.getElementById(`${valj_efb[indx].id_}_-message`).innerHTML='';
      document.getElementById(`${valj_efb[indx].id_}_-message`).style.display='none';
      return;}
    const filename =  filed.name ;
    let fileType =valj_efb[indx].file=='customize' ? filename.slice(filename.lastIndexOf('.') + 1) : filed.type;
    let icon = ``;
    const svg_file = `<svg xmlns="http://www.w3.org/2000/svg" width="45" height="45" fill="currentColor" class="bi bi-file-earmark" viewBox="0 0 16 16">
    <path d="M14 4.5V14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2h5.5zm-3 0A1.5 1.5 0 0 1 9.5 3V1H4a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V4.5z"/>
    <text x="50%" y="67%" dominant-baseline="middle" text-anchor="middle" fill="black" font-size="4">${efb_esc_efb(filename.slice(filename.lastIndexOf('.') + 1))}</text>
  </svg>`
    let box_v = `<div class="efb ">
    <button type="button" class="efb btn btn-delete btn-sm bi-x-lg efb" id="rmvFileEfb" onclick="removeFileEfb('${id}',${indx} ,${form_id})"
         aria-label="${efb_var.text.removeTheFile}" data-bs-toggle="tooltip" data-bs-placement="top" title="${efb_var.text.removeTheFile}"></button>
         <div class="efb card p-2">
          <i class="efb  ico-file ${valj_efb[indx].icon_color} text-center fs-2">${svg_file}</i>
          <span class="efb  text-muted">${efb_esc_efb(filed.name)}</span>
          </div>
    </div>`;
    const own = document.getElementById(`${id}_`);
    if (validExtensions_efb_fun(valj_efb[indx].file, fileType ,valj_efb[indx], filename, own ? own.getAttribute('accept') : '')) {
      fun_addProgessiveEl_efb(id ,0);
      let fileReader = new FileReader();
      fileReader.onload = () => {
        let fileURL = fileReader.result;
        const box = document.getElementById(`${id}_box`), had = box.contains(document.activeElement);
        if (valj_efb[indx].file == "image") {
          box.innerHTML = `<div class="efb ">
              <button type="button" class="efb btn btn-delete btn-sm bi-x-lg efb" id="rmvFileEfb" onclick="removeFileEfb('${id}',${indx},${form_id})"
                   aria-label="${efb_var.text.removeTheFile}" data-bs-toggle="tooltip" data-bs-placement="top" title="${efb_var.text.removeTheFile}"></button>
              <img src="${fileURL}" alt="image">
              </div>`;
        } else {
          box.innerHTML = box_v;
        }
        if (had) box.querySelector('#rmvFileEfb').focus({ preventScroll: true }); // the button that opened the file list is gone
      }
      fileReader.readAsDataURL(filed);
      document.getElementById(`${id}_-message`).innerHTML = "";
      document.getElementById(`${id}_-message`).style.display='none'

    } else {
      let t_m = valj_efb[indx].file!='customize'? valj_efb[indx].file : valj_efb[indx].file_ctype;
      t_m = efb_esc_efb(t_m).replaceAll(',',` ${efb_var.text.or} `);
      const m  = efb_var.text.pleaseUploadA.replace('NN', t_m);
      document.getElementById(`${id}_-message`).innerHTML = m;
      document.getElementById(`${id}_-message`).style.display='block';
      alert_message_efb('', m, 4, 'danger')
      document.getElementById(`${id}_box`).classList.remove("active");
      fileEfb = [];
    }
  }
function viewfileReplyEfb(id, indx, responseMessageId) {
    let fileType = fileEfb.type;
    const filename = fileEfb.name;
    if (validExtensions_efb_fun('allformat',fileType,indx,filename)) {
      fun_addProgessiveEl_efb('resp_file_efb' ,1);
      let fileReader = new FileReader();
      let fileURL = ''
      fileReader.onload = () => {
         fileURL = fileReader.result;
      }
      fileReader.readAsDataURL(fileEfb);
      files_emsFormBuilder.push({ id_: 'resp_file_efb', value: "@file@", state: 0, url: fileURL, type: "file", name: 'file', session: sessionPub_emsFormBuilder , amount:0 });
      const responseId = Number(responseMessageId) || Number(efb_var.msg_id) || 0;
      let responseTrack = sessionStorage.getItem('track') || '';
      if (!responseTrack && typeof valueJson_ws_messages !== 'undefined') {
        const current = valueJson_ws_messages.find(x => Number(x.msg_id) === responseId);
        responseTrack = current && current.track ? current.track : '';
      }
      const responseOptions = { response_id: responseId, response_track: responseTrack };
      if (efb_var.response_upload_token) responseOptions.response_token = efb_var.response_upload_token;
      fun_upload_file_api_emsFormBuilder('resp_file_efb', 'allformat' ,'resp',fileEfb, responseOptions);
      document.getElementById('name_attach_efb').textContent = fileEfb.name.length > 10 ? `${fileEfb.name.slice(0,7)}..` :fileEfb.name;
    } else {
      const m  = efb_var.text.pleaseUploadA.replace('NN', `${efb_var.text['media']} , ${efb_var.text['document']} ${efb_var.text['or']} ${efb_var.text['zip']}`);
      alert_message_efb('', m, 4, 'danger')
      fileEfb = [];
    }
  }
function removeFileEfb(id, indx,form_id) {
    fileEfb = "";
    if (typeof efb_upload_cancel_efb === 'function') efb_upload_cancel_efb(id, form_id); // one that is still on its way does not come back
    if (typeof efb_field_acts_efb === 'function') { efb_field_acts_efb(id, form_id, []); hide_msg_efb(document.getElementById(`${id}_-message`)); }
    indx = get_structure_by_form_id_efb(form_id).findIndex((x) => x.id_ === id);
    const had = document.getElementById(`${id}_box`).contains(document.activeElement);
    document.getElementById(`${id}_box`).innerHTML = ui_dadfile_efb(indx,true,form_id)
    setTimeout(() => {
      create_dadfile_efb(id, indx,form_id);
      document.getElementById(`${id}_`).addEventListener('change', () => {
        valid_file_emsFormBuilder(id ,'msg' ,'',form_id);
      })
      if (had && document.activeElement === document.body) document.getElementById(`${id}_b`).focus({ preventScroll: true });
    }, 500)
    if (typeof (sendBack_emsFormBuilder_pub) != "undefined") {
      let inx = get_row_sendback_by_id_efb(id);
      if (inx != -1) {
        sendBack_emsFormBuilder_pub.splice(inx, 1)
        inx = files_emsFormBuilder.findIndex(x => x.id_ == id)
        if (inx != -1) {
          files_emsFormBuilder[inx].url = "";
          files_emsFormBuilder[inx].state = 0;
        }
      }
      else {
        inx = files_emsFormBuilder.findIndex(x => x.id_ == id)
        if (inx != -1) {
          files_emsFormBuilder[inx].url = "";
          files_emsFormBuilder[inx].state = 0;
          setTimeout(() => {
            inx = get_row_sendback_by_id_efb(id);
            if (inx != -1) { sendBack_emsFormBuilder_pub.splice(inx, 1) }
          }, 100);
        }
      }
    }
    let fileIndx = files_emsFormBuilder.findIndex(x => x.id_ == id);
    if (fileIndx === -1) {
      const valj_efb_rm = get_structure_by_form_id_efb(form_id);
      const ob = valj_efb_rm ? valj_efb_rm.find(x => x.id_ === id) : null;
      if (ob) {
        files_emsFormBuilder.push({ id_: id, value: "@file@", state: 0, url: "", type: "file", name: ob.name, session: sessionPub_emsFormBuilder, form_id: form_id });
      }
    }
    fun_removeProgessiveEl_efb(id);
  }
function gm_authFailure() {
    const body = `<p class="efb fs-6 efb">${efb_var.text.aPIkeyGoogleMapsFeild} <a href="https://developers.google.com/maps/documentation/javascript/error-messages" target="blank">${efb_var.text.clickHere}</a> </p>`
    alert_message_efb(efb_var.text.error, body, 15, 'danger')
  }
set_dadfile_fun_efb = (id, indx,form_id=0) => {
    setTimeout(() => {
      if (!document.getElementById(`${id}_`)) return; // a file is there already (back from a payment): its card is shown
      create_dadfile_efb(id, indx,form_id)
      document.getElementById(`${id}_`).addEventListener('change', () => {
        valid_file_emsFormBuilder(id ,'msg' ,'',form_id);
      })
     }, 100)
  }
  create_dadfile_efb = (id, indx,form_id) => {
    const rows = typeof get_structure_by_form_id_efb === 'function' ? get_structure_by_form_id_efb(form_id) : valj_efb; // the builder's preview has only its own list
    let dropAreaEfb = document.getElementById(`${id}_box`);
    let dragTextEfb = dropAreaEfb.querySelector("h6");
    let  dragbtntEfb = document.getElementById(`${id}_b`);
    let dragInptEfb = dropAreaEfb.querySelector("input");
    dropAreaEfb.classList.remove("active");
    dragInptEfb.disabled = false;
    // The browse button for the keyboard and a screen reader too (the file input itself is hidden).
    if (!dragbtntEfb.hasAttribute('disabled')) Object.entries({ role: 'button', tabindex: '0', 'aria-labelledby': `${id}_lab ${id}_b`, 'aria-describedby': `${id}_txt ${id}-des ${id}_-message` }).forEach((a) => dragbtntEfb.setAttribute(a[0], a[1]));
    dragbtntEfb.onclick = dragbtntEfb.onkeydown = (e) => {
      if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
      e.preventDefault(); // not also through the label around it
      if (!dragbtntEfb.hasAttribute('disabled')) dragInptEfb.click();
    }
    // F07: the chosen file is this field's own (the shared global fileEfb mixed two fields up).
    dragInptEfb.addEventListener("change", function () {
      const fieldFile = this.files[0];
      dropAreaEfb.classList.add("active");
      viewfileEfb(id, indx ,fieldFile,form_id);
    });
    dropAreaEfb.addEventListener("dragover", (event) => {
      event.preventDefault();
      dropAreaEfb.classList.add("active");
      // esc_html__() phrases written as text: decoded once ("Drag &amp; Drop" was shown as it is).
      dragTextEfb.textContent = String((efb_var.text && efb_var.text.releaseToUpload) || "Release to upload").replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
    });
    dropAreaEfb.addEventListener("dragleave", () => {

      let n = (rows.find((x) => x.id_ === id) || {}).file;
      n = efb_var.text[n];
      dragTextEfb.textContent = `${efb_var.text.dragAndDropA} ${n}`.replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
    });
    dropAreaEfb.addEventListener("drop", (event) => {
      event.preventDefault();
      const droppedFile = event.dataTransfer.files[0];
      document.getElementById(`${id}_`).files=event.dataTransfer.files;
      dropAreaEfb.classList.add("active");
      viewfileEfb(id, indx ,droppedFile,form_id);
      valid_file_emsFormBuilder(id ,'msg',droppedFile,form_id)
    });
  }
    reply_attach_efb = (id, indx) => {
        const v= reply_upload_efb(id);
        const lenV=(v.length/20)+10;
        let l = document.getElementById('replay_section__emsFormBuilder');
        if(l)l.insertAdjacentHTML('beforeend', v);
        setTimeout(() => {
          let  dragbtntEfb = document.getElementById("attach_efb");
          let dragInptEfb =  document.getElementById(`resp_file_efb_`);
          if(pro_efb==true && dragInptEfb){
          dragInptEfb.addEventListener("change", function () {
            fileEfb = this.files[0];
            viewfileReplyEfb('resp_file_efb_', indx, id);
          });
        }
        }, lenV);
      }
  function renderCanvas_efb() {
    return;
  }
function fun_clear_esign_efb(id) {
    const canvas = document.getElementById(`${id}_`);
    const sigData = document.getElementById(`${id}-sig-data`);
    if (!canvas || !sigData) return;
    sigData.value = "Data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw=="
    const c2d = canvas.getContext("2d");
    c2d.clearRect(0, 0, canvas.width, canvas.height);
    var w = canvas.width;
    canvas.width = 1;
    canvas.width = w;
    // BUG-01: the next stroke sizes the blank canvas to its box again (efb_esign_fit_efb) and sets the pen.
    canvas._efbInk = false;
    efb_esign_pen_efb(c2d, 1);
    const o = [{ id_: id }];
    const indx = get_row_sendback_by_id_efb(id);
    if (indx != -1) sendBack_emsFormBuilder_pub.splice(indx, 1)
    // F10-E: a typed name goes with the drawing.
    if (typeof window !== 'undefined' && window.EFBSign) window.EFBSign.cleared(id);
  }
  window.requestAnimFrame = ((callback) => {
    return window.requestAnimationFrame ||
      window.webkitRequestAnimationFrame ||
      window.mozRequestAnimationFrame ||
      window.oRequestAnimationFrame ||
      window.msRequestAnimaitonFrame ||
      function (callback) {
        window.setTimeout(callback, 1000 / 60);
      };
  })();
  function getmousePostion_efb(canvasDom, mouseEvent) {
    let rct = canvasDom.getBoundingClientRect();
    return {
      y: mouseEvent.clientY - rct.top ,
      x: mouseEvent.clientX - rct.left
    }
  }
  function getTouchPos_efb(canvasDom, touchEvent) {
    let rct = canvasDom.getBoundingClientRect();
    return {
      y: touchEvent.touches[0].clientY - rct.top,
      x: touchEvent.touches[0].clientX - rct.left
    }
  }
  /* Guarded: public/assets/js/core-efb.js defines the multi-form-aware yesNoGetEFB
     used on live forms. When both scripts load on the same page (a yesNo field
     marks the form as needing pro_els-efb.js), this must not clobber that version
     with the simpler builder-preview fallback below. */
  if (typeof window.yesNoGetEFB !== 'function') {
    window.yesNoGetEFB = function yesNoGetEFB(v, id, idl) {
      if (typeof (sendBack_emsFormBuilder_pub) == "undefined") return;
      const otherId = idl.slice(-4) == '_b_2' ? `${id}_b_1` : `${id}_b_2`;
      const otherBtn = document.getElementById(otherId);
      if (otherBtn) otherBtn.classList.remove('btn-set');
      const clickedBtn = document.getElementById(idl);
      if (clickedBtn && !clickedBtn.classList.contains('btn-set')) clickedBtn.classList.add('btn-set');

      const indx = valj_efb.findIndex(x => x.id_ == id);
      if (indx === -1) return;

      const o = { id_: id, name: valj_efb[indx].name, amount: valj_efb[indx].amount, type: "yesNo", value: v, session: sessionPub_emsFormBuilder };
      fun_sendBack_emsFormBuilder(o);
    };
  }
  async function fun_get_rating_efb(v, no,form_id=0) {
    document.getElementById(`${v}-stared`).value = no;
    document.getElementById(`${v}-star${no}`).checked = true;
    if (typeof (sendBack_emsFormBuilder_pub) != "undefined") {
       if(form_ID_emsFormBuilder!=parseInt(form_id) || valj_efb.length<1)valj_efb = await fun_valj_efb_run(form_id);
      const indx = valj_efb.findIndex(x => x.id_ == v);
      const o = [{ id_: v, name: valj_efb[indx].name, amount: valj_efb[indx].amount, type: "rating", value: no, session: sessionPub_emsFormBuilder,form_id:form_id }];
      fun_sendBack_emsFormBuilder(o[0]);
    }
  }

  fun_addProgessiveEl_efb=(id,state)=>{
  let newEl = document.createElement('div');
  const elId = `${id}-prG`;
  newEl.setAttribute("id",elId)
  newEl.className = "efb mt-3 mx-1"
    if(document.getElementById(`${id}-prG`)==null){
      const box = state==0 ? document.getElementById(`${id}_box`) : null; // under its own field, also in a second form of the page
      if (box) box.insertAdjacentElement('afterend', newEl);
      else document.getElementById(state==0 ? "view-efb" : 'replay_section__emsFormBuilder').append(newEl);
    }
  document.getElementById(elId).innerHTML = `<div class="efb d-flex justify-content-center"><div class="efb progress w-100" id="${id}-prA">
  <div id="${id}-prB" class="efb  text-light text-center btn-pinkEfb progress-bar-striped progress-bar-animated" role="progressbar" aria-valuemin="0" aria-valuemax="100" style="width:1%;">
        1%
        </div>
    </div></div>`;
  }
  fun_removeProgessiveEl_efb=(id)=>{
    const el = document.getElementById(`${id}-prG`);
    if (el) el.remove();
  }
  reply_upload_efb =(msg_id)=>{
      let btnC = '<!--efb.app-->'
    if( pro_efb==true){
       if (page_state_efb=="panel") btnC =`<div class="efb col fs-5 h-d-efb pointer-efb text-darkb d-flex justify-content-end">
       <button type="button" class="efb btn mt-1 efb ${stock_state_efb ==true ? 'btn-outline-success' :"btn-outline-pink"} fs-6" onclick="closed_resp_emsFormBuilder(${msg_id})" data-state="${stock_state_efb ==true ? 1 :0}" id="respStateEfb" disabled>
           ${stock_state_efb ==true ?  efb_var.text.open : efb_var.text.close}
      </button></div>`
      const attach_efb = document.getElementById('attach_efb');
      if(attach_efb) return '';
      if(setting_emsFormBuilder.hasOwnProperty('dsupfile')  && setting_emsFormBuilder.dsupfile==false && efb_var.hasOwnProperty('setting')==false) return '';
      return  `<div class="efb form-check">
      <div class="efb btn btn-light text-dark fs-6 cursor-hand" id="attach_efb">
      <i class="bi bi-paperclip"></i><span id="name_attach_efb">${efb_var.text.file}</span>
      <input type="file" id="resp_file_efb_" name="file"  data-id="${msg_id}" >
      </div>
      ${btnC}
    </div>`
    }else{
      const $pr = `<a type="button" class="efb pro-v-btn" data-bs-toggle="tooltip" data-bs-placement="top" title="${efb_var.text.fieldAvailableInProversion}" data-original-title="${efb_var.text.fieldAvailableInProversion}" aria-label="${efb_var.text.upgFtrReplyAttach || efb_var.text.file}" role="button" tabindex="0" data-efb-lock="setting:reply_attachments" onclick="event.stopPropagation();efb_upgrade_prompt_efb({feature:'setting:reply_attachments', fallback:'free_plus', origin:'responses', opener:this})"><i class="efb  bi-gem text-light" aria-hidden="true"></i></a>`;
      if (page_state_efb=="panel") btnC =`<div class="efb col fs-5 h-d-efb pointer-efb text-darkb d-flex justify-content-end">
      <button type="button" class="efb btn mt-1 efb ${stock_state_efb ==true ? 'btn-outline-success' :"btn-outline-pink"} "id="respStateEfb">
      <i class="efb  bi-x-lg mx-1 efb mobile-text">${stock_state_efb ==true ?  efb_var.text.open : efb_var.text.close}</i>
      ${$pr}
     </button></div>`;
      return `<div class="efb form-check">
      <div class="efb btn btn-light text-dark fs-6" id="attach_efb" >
      <i class="bi bi-paperclip"></i><span id="name_attach_efb">${efb_var.text.file}</span>
        ${$pr}
      </div>
       ${btnC}
    </div>`
    }
}
function closed_resp_emsFormBuilder(msg_id){
  /* Read the thread's state here, not when the person answers the dialog:
     stock_state_efb is rewritten by every message that gets rendered, so by
     the time the dialog is answered it may be describing another thread. */
  const wasOpen = stock_state_efb;
  const msg = wasOpen==false ? efb_var.text.clsdrspnsM : efb_var.text.clsdrspnsMo;
  const body = efb_build_confirm_body('warning', 'bi-exclamation-triangle', efb_var.text.close, msg, '');
  /* The confirm button only exists once this dialog is on screen, hence
     onShown. {replace} because the button that asks for this dialog lives
     inside the response box, which is itself painted into the shared shell:
     without it the question would be parked until the person closed the
     response box by hand, which is precisely the dialog they were answering.
     {flow} so a second click supersedes the first ask instead of queueing a
     duplicate behind it. */
  const painted = show_modal_efb(body, efb_var.text.close, 'efb bi-exclamation-triangle mx-2', 'deleteBox', {
    flow: 'resp-state',
    replace: true,
    onShown: () => {
      const confirmBtn = document.getElementById('modalConfirmBtnEfb');
      if (!confirmBtn) return;
      confirmBtn.addEventListener("click", (e) => {
        close_resp_efb(msg_id,wasOpen);
        activeEl_efb = 0;
        state_modal_show_efb(0)
      })
    }
  });
  if (painted) state_modal_show_efb(1);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
close_resp_efb=(id,s)=>{
  const ob = s==1 ? [{id_:'message', name:'message', type:'opened', amount:0, value: efb_var.text.clsdrspo, by: ajax_object_efm.user_name , session: sessionPub_emsFormBuilder}] : [{id_:'message', name:'message', type:'closed', amount:0, value: efb_var.text.clsdrspn, by: ajax_object_efm.user_name , session: sessionPub_emsFormBuilder}]
  sendBack_emsFormBuilder_pub= ob;
  fun_send_replayMessage_ajax_emsFormBuilder(sendBack_emsFormBuilder_pub, id)
}
/* A scale (stars, 0-10) is a radio group: the chosen point is checked and the group's one Tab stop; the arrow keys choose, as in a radio field. */
function efb_scale_state(el) {
  if (el.getAttribute('role') !== 'radio') return;
  for (const p of el.parentElement.querySelectorAll('[role="radio"]')) { const on = p === el; p.setAttribute('aria-checked', String(on)); p.tabIndex = on ? 0 : -1; }
}
document.addEventListener('keydown', (e) => {
  const t = e.target;
  if (e.ctrlKey || e.altKey || e.metaKey || !t.matches || !t.matches('[role="radio"][data-point]:not(.disabled)')) return;
  const all = [...t.parentElement.querySelectorAll('[role="radio"]')], n = all.length, rtl = getComputedStyle(t).direction === 'rtl' ? -1 : 1;
  const by = { ArrowRight: rtl, ArrowLeft: -rtl, ArrowDown: 1, ArrowUp: -1 }[e.key];
  const to = by ? all[(all.indexOf(t) + by + n) % n] : { Home: all[0], End: all[n - 1], Enter: t, ' ': t }[e.key];
  if (!to) return;
  e.preventDefault();
  to.focus();
  to.click();
});
async function fun_point_rating(el) {
  efb_scale_state(el);
  const id = el.dataset.id;
  for (let l of document.querySelectorAll(`[data-id="${id}"]`)) {
      if (Number(l.dataset.point) <= Number(el.dataset.point)) {
          l.className = btnChangerEfb(l.className, pub_bg_button_color_efb);
      } else {
          l.className = btnChangerEfb(l.className, 'btn-secondary');
      }
  }
  document.getElementById(id + '-point-rating').value = el.dataset.point;
  let form_id =0;
  if(state_efb=='run'){
    if(valj_efb_new){
        form_id = el.dataset.formid;
         if(form_ID_emsFormBuilder!=parseInt(form_id) || valj_efb.length<1) valj_efb= await fun_valj_efb_run(form_id)
    }
      const v = valj_efb.find(x=>x.id_ ==id);
      if(v.type=="r_matrix"){
          const o = [{ id_ob: v.id_, name: v.value,id_:v.parent, amount: v.amount, type: v.type, value: el.dataset.point, session: sessionPub_emsFormBuilder, form_id: form_id }];
      fun_sendBack_emsFormBuilder(o[0]);
          const l = valj_efb.filter(obj => {
              return obj.parent == v.parent
            })
          const p = valj_efb.find(x=>x.id_ ==v.parent);
          if(p.required==true){
              setTimeout(() => {
                  const o_r = sendBack_emsFormBuilder_pub.filter(obj => {
                      return obj.parent == v.parent
                    })
                  if(l.length==o_r.length){
                  }
              }, 500);
          }
      }else{
      const o = [{ id_: v.id_, name: v.name, amount: v.amount, type: v.type, value: el.dataset.point, session: sessionPub_emsFormBuilder, form_id: form_id }];
      fun_sendBack_emsFormBuilder(o[0]);
      }
  }
}
async function fun_nps_rating(el){
  efb_scale_state(el);
  const id = el.dataset.id;
  el.className = btnChangerEfb(el.className, pub_bg_button_color_efb);
  for (let l of document.querySelectorAll(`[data-id="${id}"]`)) {
      if (Number(l.dataset.point) != Number(el.dataset.point)) {
          l.className = btnChangerEfb(l.className, 'btn-outline-secondary');
      }
  }
  document.getElementById(id + '-nps-rating').value = el.dataset.point;
  if(state_efb=='run'){
      const form_id = el.dataset.formid;
      if(form_ID_emsFormBuilder!=parseInt(form_id) || valj_efb.length<1)valj_efb= await fun_valj_efb_run(form_id)
      const v = valj_efb.find(x=>x.id_ ==id);
      const o = [{ id_: v.id_, name: v.name, amount: v.amount, type: v.type, value: el.dataset.point, session: sessionPub_emsFormBuilder, form_id: form_id }];
      fun_sendBack_emsFormBuilder(o[0]);
  }
}
function fun_switch_efb(el){
  if(state_efb!='run'){ return}
  const v = valj_efb.find(x=>x.id_ ==el.dataset.vid);
  const form_id = el.dataset.formid || 0;
  setTimeout(() => {
          let o = [{ id_: v.id_, name: v.name, amount: v.amount, type: v.type, value: "1", session: sessionPub_emsFormBuilder, form_id: form_id }];
          if(el.classList.contains('active')==false){
            o[0].value="0";
          }
          fun_sendBack_emsFormBuilder(o[0]);
  }, 100);
}
function create_intlTelInput_efb(rndm,iVJ,previewSate,corner){
  let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : '';
  load_intlTelInput_efb(rndm,iVJ)
  const formId = valj_efb[iVJ].form_id || 0;
  return `
  <input type="tel" autocomplete="tel" class="efb  input-efb intlPhone px-2 mb-0 emsFormBuilder_v form-control ${valj_efb[iVJ].el_border_color}  ${valj_efb[iVJ].el_height} ${corner} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-id="${rndm}-el" data-formid="${formId}" data-vid='${rndm}' id="${rndm}_" aria-required="${valj_efb[iVJ].required==1 ? true : false}" aria-label="${efb_esc_efb(valj_efb[iVJ].name)}"  ${valj_efb[iVJ].message!='' ? `aria-describedby="${valj_efb[iVJ].id_}-des"` : ""}  ${valj_efb[iVJ].value.length > 0 ? `value="${efb_esc_efb(valj_efb[iVJ].value)}"` : ''} ${previewSate != true ? 'readonly' : ''} ${disabled}>
 `;
}

load_intlTelInput_efb = (rndm, iVJ, tries = 0) => {
  setTimeout(() => {
    /* A6: the library is a separate script that a cache plugin may delay; wait for it
       (every 0.8 s, about 12 minutes at most) instead of throwing. */
    if (typeof window.intlTelInput !== 'function') {
      if (tries < 900) load_intlTelInput_efb(rndm, iVJ, tries + 1);
      return;
    }
    // On a page with several forms valj_efb may be another form's by now: the field's own row, by its id.
    const rowEl = document.getElementById(rndm + "_");
    const own = rowEl && typeof get_structure_by_form_id_efb === 'function' ? get_structure_by_form_id_efb(rowEl.dataset.formid) : null;
    const row = (Array.isArray(own) && own.find((x) => x && x.id_ === rndm)) || valj_efb.find((x) => x && x.id_ === rndm) || valj_efb[iVJ] || {};
    const onlyCountries = Array.isArray(row.c_c) && row.c_c.length > 0 ? row.c_c : "";
    const forceIntlContainerRtlEfb = (inputEl) => {
      if (!inputEl) return;

      const hasRtlScope = inputEl.closest('[dir="rtl"]') || document.documentElement.getAttribute('dir') === 'rtl';
      if (!hasRtlScope) return;

      const itiContainer = inputEl.closest('.iti');
      if (!itiContainer) return;

      const countryContainer = itiContainer.querySelector('.iti__country-container');
      if (countryContainer) {
        countryContainer.style.setProperty('left', 'auto', 'important');
        countryContainer.style.setProperty('right', '0', 'important');
        countryContainer.style.setProperty('inset-inline-start', 'auto', 'important');
        countryContainer.style.setProperty('inset-inline-end', '0', 'important');
      }

      inputEl.setAttribute('dir', 'ltr');
      inputEl.style.setProperty('direction', 'ltr', 'important');
      inputEl.style.setProperty('text-align', 'left', 'important');
      inputEl.style.setProperty('unicode-bidi', 'plaintext', 'important');
    };
    let iti;
    const el_mobile = document.getElementById(rndm + "_");
    if (!el_mobile) {
      return;
    }
    if(efb_var.length<1) efb_var = ajax_object_efm
    const ulitisJs = efb_var.images.hasOwnProperty('utilsJs') ? efb_var.images.utilsJs  : el_mobile.dataset.utilsjs;

      /* Without a selected country a number typed the local way ("0912 345 6789",
         the very format of the placeholder) failed as "invalid country code", and
         an optional field was then left out of the entry without a word. Start
         from the country of the site's language (fa_IR -> ir) unless the form
         limits the countries and that one is not among them. */
      // wp_lan is the full WordPress locale (fa_IR); "language" may be the short code (fa).
      const siteLocale = String((efb_var && (efb_var.wp_lan || efb_var.language)) || document.documentElement.lang || '').replace('-', '_');
      const siteCountry = siteLocale.split('_')[1] || '';
      const initialCountry = /^[a-z]{2}$/i.test(siteCountry) && (!Array.isArray(onlyCountries) || onlyCountries.length === 0 || onlyCountries.map(c => String(c).toLowerCase()).includes(siteCountry.toLowerCase())) ? siteCountry.toLowerCase() : '';
      const itiOptions = {
          onlyCountries: onlyCountries,
          nationalMode: true,
          autoPlaceholder: "polite",
          placeholderNumberType: "MOBILE",
          loadUtils: () => import(ulitisJs),
      };
      if (initialCountry) itiOptions.initialCountry = initialCountry;
      iti = window.intlTelInput.getInstance?.(el_mobile); // the form's inline script may have set it up already
      if (iti?.ui?.telInput !== el_mobile) iti = window.intlTelInput(el_mobile, itiOptions);
        forceIntlContainerRtlEfb(el_mobile);
      // Persian and Arabic-Indic digits (phone keyboards in Iran and the Arab world) to 0-9.
      el_mobile.addEventListener('input', function () {
          if (typeof efb_ascii_digits_efb !== 'function') return;
          const ascii = efb_ascii_digits_efb(el_mobile.value);
          if (ascii !== el_mobile.value) {
              const pos = el_mobile.selectionStart;
              el_mobile.value = ascii;
              try { el_mobile.setSelectionRange(pos, pos); } catch (e) {}
          }
      });

      // On a form's page one function reads the number (core-efb.js); what follows is for the builder.
      if (typeof efb_mobile_bind_efb === 'function') { efb_mobile_bind_efb(el_mobile); return; }
      el_mobile.addEventListener('blur', function () {
          const errorMap = [
              efb_var.text.cpnnc,
              efb_var.text.icc,
              efb_var.text.cpnts,
              efb_var.text.cpntl,
              efb_var.text.cpnnc
          ];

          el_mobile.classList.remove("border-danger", "border-success");
          const messageEl = document.getElementById(rndm + "_-message");
          messageEl.innerHTML = "";
          messageEl.classList.remove("d-block");
          messageEl.classList.add("d-none");
          if (typeof efb_clear_field_error_efb === 'function') efb_clear_field_error_efb(el_mobile); // F16: aria-invalid off too

          if (el_mobile.value.trim()) {
              const form_id = el_mobile.dataset.formid ?? 0;
              if (iti.isValidNumber()) {
                  el_mobile.classList.add("border-success");

                  const countryData = iti.getSelectedCountryData();
                  const countryCode = countryData.dialCode;
                  const iso2 = countryData.iso2;
                  const countryName = countryData.name;

                  const value = iti.getNumber();
                  const nationalNumber = iti.getNumber(window.intlTelInput?.utils?.numberFormat?.NATIONAL || 1);

                  if (typeof sendback_state_handler_efb_v4 === 'function') sendback_state_handler_efb_v4(rndm, true, 0, form_id);
                  iVJ = valj_efb.findIndex(x => x.id_ == rndm);
                  fun_sendBack_emsFormBuilder({
                      id_: valj_efb[iVJ].id_,
                      name: valj_efb[iVJ].name,
                      id_ob: valj_efb[iVJ].id_,
                      amount: valj_efb[iVJ].amount,
                      type: valj_efb[iVJ].type,
                      value: value,
                      session: sessionPub_emsFormBuilder,
                      form_id: form_id
                  });
              } else {
                  el_mobile.classList.add("border-danger");

                  let errorCode = iti.getValidationError();
                  errorCode = errorMap[errorCode] ? errorMap[errorCode] : errorMap[0];

                  // F16: as text, with aria-invalid and the message in aria-describedby (the page's helper when it has one).
                  if (typeof efb_set_field_error_efb === 'function') { messageEl.classList.remove("d-none"); efb_set_field_error_efb(el_mobile, errorCode); }
                  else { messageEl.textContent = errorCode; messageEl.classList.remove("d-none"); messageEl.classList.add("d-block"); }

                  let inx = get_row_sendback_by_id_efb(rndm);
                  if (inx !== -1) {
                      sendBack_emsFormBuilder_pub.splice(inx, 1);
                  }
                  // A number that was typed but is not valid keeps the form from being
                  // sent, as other invalid fields do; it was silently left out before.
                  if (typeof sendback_state_handler_efb_v4 === 'function') sendback_state_handler_efb_v4(rndm, false, 0, form_id);
              }
          } else if (typeof sendback_state_handler_efb_v4 === 'function') {
              // Emptied again: an optional field is fine without a number.
              sendback_state_handler_efb_v4(rndm, true, 0, el_mobile.dataset.formid ?? 0);
          }
      });
  }, 800);
};

add_new_imgRadio_efb=(idin, value, id_ob, tag, parentsID)=>{
 const idx = valj_efb.findIndex(x=>x.id_==id_ob)
 const temp = fun_imgRadio_efb(id_ob,"null",valj_efb[idx]);
  return`<div class="efb  form-check imgRadio col-md-4 mx-0 px-2 efb2" data-parent="${parentsID}" data-id="${efb_esc_efb(id_ob)}"  id="${efb_esc_efb(id_ob)}-v">
  <input class="efb  form-check-input " type="radio" name="${parentsID}"  value="${efb_esc_efb(value)}" id="${efb_esc_efb(idin)}" data-id="${efb_esc_efb(idin)}-id" data-op="${efb_esc_efb(idin)}" disabled>
  ${temp}
  </div>`;
}
function terms_el_pro_efb(previewSate, rndm,iVJ){
  let disabled = valj_efb[iVJ].hasOwnProperty('disabled') &&  valj_efb[iVJ].disabled==1? 'disabled' : '';
  return `<div class="efb  form-check">
  <textarea class="efb  form-control ${valj_efb[iVJ].el_border_color} ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-id="${rndm}-el" data-vid='${rndm}' id="${rndm}_" ${previewSate != true ? 'readonly' : ''} ${disabled}>${efb_esc_efb(valj_efb[iVJ].value_text)}</textarea>
  <input class="efb  form-check-input ${valj_efb[iVJ].el_border_color} ${valj_efb[iVJ].el_height} ${valj_efb[iVJ].el_text_color} ${valj_efb[iVJ].required == 1 || valj_efb[iVJ].required == true ? 'required' : ''}  efbField efb1 ${valj_efb[iVJ].classes.replace(`,`, ` `)}" data-css="${rndm}" data-id="${rndm}-el" data-vid='${rndm}' id="${rndm}_" type="checkbox" ${valj_efb[iVJ].value.length > 0 ? `value="${efb_esc_efb(valj_efb[iVJ].value)}"` : ''} ${previewSate != true ? 'readonly' : ''} ${disabled}>
  <label class="efb  form-check-label" for="${rndm}_">${efb_esc_efb(valj_efb[iVJ].value)}</label>
  </div>`;
}
const fun_check_link_city_efb = async (iso2_country, iso2_statePove, indx, form_id) => {
  if (form_ID_emsFormBuilder !== parseInt(form_id)) {
    valj_efb = await fun_valj_efb_run(form_id);
  }

  if (!Array.isArray(valj_efb) || indx < 0 || indx >= valj_efb.length) return;

  let indx_state = -1;
  let id_city = '';

  const base = valj_efb[indx];
  const amount = efbOrderOf(base);

  let i = indx;
  const len = valj_efb.length;
  // F17: a province of a name / address group drives the city of the same group.
  if (base && base.cmp_grp) {
    indx_state = valj_efb.findIndex(x => x && x.cmp_grp === base.cmp_grp && (x.type === 'cityList' || x.type === 'city'));
    if (indx_state !== -1) id_city = valj_efb[indx_state].id_;
    i = len;
  }
  while (i < len) {
    const item = valj_efb[i];
    if (efbOrderOf(item) > amount) {
      const t = item.type;
      if (t === 'city' || t === 'cityList') {
        indx_state = i;
        id_city = item.id_;
        break;
      }
    }
    i++;
  }

  if (indx_state === -1) return;
  const row = valj_efb[indx_state];
  const cc = String(iso2_country   || '').toLowerCase();
  const ss = String(iso2_statePove || '').toLowerCase();
  const rc = String(row.country    || '').toLowerCase();
  const rs = String(row.statePov   || '').toLowerCase();
  if (rc === cc && rs === ss) return;
  if (Array.isArray(sendBack_emsFormBuilder_pub) && id_city) {
    sendBack_emsFormBuilder_pub = sendBack_emsFormBuilder_pub.filter(obj => obj.id_ !== id_city);
  }
  row.country = iso2_country;
  row.statePov = iso2_statePove;
  for (let j = valj_efb.length - 1; j >= 0; j--) {
    const it = valj_efb[j];
    if (it && it.parent === row.id_) {
      valj_efb.splice(j, 1);
    }
  }

  callFetchCitiesEfb(`${row.id_}_options`, iso2_country, iso2_statePove, indx_state, 'pubSelect');
};

function clean_options_select_efb(id){
  let el = document.getElementById(id+'_options');
  if(el){
    el.innerHTML = `<option value="">${efb_var.text.nothingSelected}</option>`;
    for(let i =0; i < valj_efb.length; i++){
      if(valj_efb[i].hasOwnProperty('parent') && valj_efb[i].parent==id){
        valj_efb.splice(i,1);
        i--;
      }
    }
  }
}
/* The newest question of each list (a counter by its id): a slow answer for the state or country chosen before never
 * overwrites the list of the one chosen now. */
const efb_geo_asked = {};
async function callFetchCitiesEfb(idField,iso2_country,iso2_statePove, indx_state,fieldType,autofilled=false) {
  let state_el= document.getElementById(idField)
  if(state_el!=null){
  state_el.innerHTML = "";
  state_el.innerHTML = `<option value="">${efb_var.text.loading}</option>`;
  state_el.classList.add('is-loading');
  state_el.setAttribute('aria-busy', 'true');
  state_el.disabled=true;
  }

  if(autofilled){
    const id_valj = valj_efb[indx_state].id_;
    const s_index =  sendBack_emsFormBuilder_pub.findIndex(x=>x.id_==id_valj);
    if(s_index!=-1){
      const row_sb = sendBack_emsFormBuilder_pub[s_index-1];
        if(s_index-1>1 && row_sb.type==='stateProvince'){
        iso2_country = row_sb.cont_;
        iso2_statePove = row_sb.statePrev_
        }
    }

  }
   clean_options_select_efb(valj_efb[indx_state].id_);
  const asked = efb_geo_asked[idField] = (efb_geo_asked[idField] || 0) + 1;
  let result = await efb_fetch_address_json_efb(`json/cites/${iso2_country.toLowerCase()}/${iso2_statePove.toLowerCase()}.json`);
  if (efb_geo_asked[idField] !== asked) return;
  // A list without a single city is no list: the visitor types the city.
  if(!result || result.s==false || (fieldType=='pubSelect' && !Object.keys(result.r || {}).length)){
    // F17: the city of a cascading address becomes a text box instead (the form is never stuck).
    if (window.EFBNameAddr && window.EFBNameAddr.cityFailed(state_el)) return;
    efb_address_fetch_failed_efb(state_el);
    return;
  }
  let opt = `<option selected disabled>${efb_var.text.nothingSelected}</option>`;
  for(let i =0; i < valj_efb.length; i++){
    if(valj_efb[i].hasOwnProperty('parent') && valj_efb[i].parent==valj_efb[indx_state].id_){
      valj_efb.splice(i,1);
      i--;
    }
  }

  if(autofilled){
    const id_valj = valj_efb[indx_state].id_;
    const s_index =  sendBack_emsFormBuilder_pub.findIndex(x=>x.id_==id_valj);
    if(s_index!=-1){
      const row_sb = sendBack_emsFormBuilder_pub[s_index-1];
        if(s_index-1>1 && row_sb.type==='stateProvince'){
        iso2_country = row_sb.cont_;
        iso2_statePove = row_sb.statePrev_
        }
    }

  }
  for (const key in result.r) {
    const n = efb_remove_forbidden_chrs(result.r[key].n);
    const l = efb_remove_forbidden_chrs(result.r[key].l);
    let value = result.r[key].n==result.r[key].l || result.r[key].l.length<1 ? n : `${l} (${n})`;
    let id_op= result.r[key].n.replaceAll(' ','_').toLowerCase();
    id_op = efb_remove_forbidden_chrs(id_op).replaceAll(' ','_');
    const rnd = Math.random().toString(36).replace(/[^a-z]+/g, '').substr(0, 2);
    const id = efb_remove_forbidden_chrs(result.r[key].n.toLowerCase()).replaceAll(' ','_') ;
    if(valj_efb[indx_state].hasOwnProperty('stylish') && Number(valj_efb[indx_state].stylish)>1){
      value =  Number(valj_efb[indx_state].stylish)==2 && l.length>1 ? l : n;
     }
    if(fieldType=="pubSelect"){
      valj_efb.push(
        {
          "id_": id +'-efb'+rnd,
          "dataId": id+'-efb'+rnd+"-id",
          "parent":valj_efb[indx_state].id_,
          "type": "option",
          "value": value,
          's2': id,
          "id_op": id_op,
          "step": valj_efb[indx_state].step,
          "amount": valj_efb[indx_state].amount,
          "n":n,
          "l": l,
      });
    }else if(fieldType=="getCitiesEfb"){
      const selected = id.toLowerCase()==valj_efb[indx_state].statePov.toLowerCase()  ? 'selected' : '';
      opt +=`<option value="${id.toLowerCase()}" ${selected}>${value}</option>`
    }
  }
  if(fieldType=="pubSelect"){

    Object.assign(valj_efb[indx_state],{'linked':true});
     opt += statePrevion_el_pro_efb(valj_efb[indx_state].id_, '', '', '', true,autofilled);
  }
  if(state_el!=null){
    state_el.innerHTML='';
    state_el.innerHTML=opt;
    state_el.classList.remove('is-loading');
    state_el.removeAttribute('aria-busy');
  state_el.disabled = false;
    // F17: an earlier province's list could not load and a text box took the city's place: the list is back.
    if (window.EFBNameAddr && window.EFBNameAddr.cityRestored) window.EFBNameAddr.cityRestored(state_el);
  }else{
    setTimeout(() => {
      state_el = document.getElementById(idField);
      state_el.innerHTML=opt;
      state_el.classList.remove('is-loading');
    }, 2000);
  }
  return state_el!=null ? result : opt;
}
fun_check_link_state_efb=async(iso2_country , indx,form_id)=>{
 if(!iso2_country) return;
 let indx_state =-1;
 if(form_ID_emsFormBuilder!=parseInt(form_id) || valj_efb.length<1 )valj_efb= await fun_valj_efb_run(form_id);
  for (let i = indx+1; i < valj_efb.length; i++) {
    if(valj_efb[i].type=='option'){
    /* Compared as numbers: after Save every amount is a string, and "10" > "9" is
       false as text, so a state list right after a single-digit country never
       followed the country again (the city link below always used Number()). */
    }else if((valj_efb[i].type=='statePro' || valj_efb[i].type=='stateProvince') && efbOrderOf(valj_efb[i])>efbOrderOf(valj_efb[indx])){
      indx_state =i;
      break;
    }else{
      return;
    }
  }

  if(indx_state === -1 || !valj_efb[indx_state]) return;
  let state_el = document.getElementById(valj_efb[indx_state].id_+'_options');
   if(valj_efb[indx_state].country==iso2_country) return;
  valj_efb[indx_state].country=iso2_country;
  efb_city_after_country_efb(indx_state);
  for(let i =0; i < valj_efb.length; i++){
    if(valj_efb[i].hasOwnProperty('parent') && valj_efb[i].parent==valj_efb[indx_state].id_){
      valj_efb.splice(i,1);
      i--;
    }
  }
   await callFetchStatesPovEfb(valj_efb[indx_state].id_+'_options', iso2_country, indx_state,'pubSelect');
}
/* The country changed: the city list of the country before (the form's default, e.g. GB) or the city typed for it
 * goes; the list waits for the new province ("Choose the province first"), which loads its own cities. The city of the
 * same address group, or a city right after the province in a form without groups. */
function efb_city_after_country_efb(indx_state) {
  const st = valj_efb[indx_state];
  let ic = -1;
  if (st && st.cmp_grp) {
    ic = valj_efb.findIndex(x => x && x.cmp_grp === st.cmp_grp && (x.type === 'cityList' || x.type === 'city'));
  } else {
    for (let i = indx_state + 1; i < valj_efb.length; i++) {
      const t = valj_efb[i] && valj_efb[i].type;
      if (t === 'option') continue;
      if (t === 'cityList' || t === 'city') ic = i;
      break;
    }
  }
  if (ic === -1) return;
  const row = valj_efb[ic];
  efb_geo_asked[row.id_ + '_options'] = (efb_geo_asked[row.id_ + '_options'] || 0) + 1; // a list still on its way is of the country before
  const el = document.getElementById(row.id_ + '_options');
  if (el && window.EFBNameAddr && window.EFBNameAddr.cityRestored) window.EFBNameAddr.cityRestored(el);
  for (let j = valj_efb.length - 1; j >= 0; j--) {
    if (valj_efb[j] && valj_efb[j].parent === row.id_) valj_efb.splice(j, 1);
  }
  row.statePov = '';
  if (typeof sendBack_emsFormBuilder_pub !== 'undefined' && Array.isArray(sendBack_emsFormBuilder_pub)) sendBack_emsFormBuilder_pub = sendBack_emsFormBuilder_pub.filter(x => x.id_ !== row.id_);
  if (el) {
    // The phrase is esc_html__() output, written as HTML like the other placeholders of these lists (decoded once).
    el.innerHTML = `<option disabled selected id="efbNotingSelected">${efb_var.text.addrPickStateFirst || efb_var.text.nothingSelected}</option>`;
    el.disabled = true;
  }
}
async function callFetchStatesPovEfb(idField,iso2_country, indx_state,fieldType,autofilled=false) {
  if(!iso2_country) return;
  let state_el= document.getElementById(idField)
  if(state_el!=null){
    state_el.innerHTML = `<option value="">${efb_var.text.loading}</option>`;
    state_el.classList.add('is-loading');
    state_el.disabled=true;
  }
  iso2_country = iso2_country.toLowerCase()
  const asked = efb_geo_asked[idField] = (efb_geo_asked[idField] || 0) + 1;
  // The state chosen in the country before is no answer any more, whatever comes of the new list.
  if (fieldType == 'pubSelect' && !autofilled && valj_efb[indx_state]) fun_remove_row_sendback_efb(valj_efb[indx_state].id_);
  if(sessionStorage.getItem('fetech_result_iso2_country')==iso2_country && sessionStorage.getItem('fetech_result_states')!=null){
    const result = JSON.parse(sessionStorage.getItem('fetech_result_states'));
    return parsing_result_json_smart_address_efb(fieldType,indx_state,idField,result, autofilled);
  }
   valj_efb[indx_state].hasOwnProperty('country') ? valj_efb[indx_state].country=iso2_country : Object.assign(valj_efb[indx_state], {country:iso2_country});
   clean_options_select_efb(valj_efb[indx_state].id_);

   try {
    let result = await efb_fetch_address_json_efb(`json/states/${iso2_country}.json`);
    if (efb_geo_asked[idField] !== asked) return;
    if(!result || result.s==false || (fieldType=='pubSelect' && !Object.keys(result.r || {}).length)){
      // F17: a fixed country's province list the page loads becomes a text box instead (the form is never stuck).
      if (window.EFBNameAddr && window.EFBNameAddr.listFailed && window.EFBNameAddr.listFailed(state_el)) return;
      efb_address_fetch_failed_efb(state_el);
      return;
    }
  const json_result =JSON.stringify(result)
  sessionStorage.setItem('fetech_result_states', json_result);
  sessionStorage.setItem('fetech_result_iso2_country', iso2_country);

  return parsing_result_json_smart_address_efb(fieldType,indx_state,idField,result, autofilled);
} catch (error) {
  if (window.EFBNameAddr && window.EFBNameAddr.listFailed && window.EFBNameAddr.listFailed(state_el)) return false;
  efb_address_fetch_failed_efb(state_el);
}

return false;
}

/* Country/state/city lists: from the Offline add-on's own files when it is
 * installed (no outside CDN, which can be unreachable from some networks),
 * with the CDN as the second try, and the reverse never leaves the field
 * waiting: a failed fetch gives the select back with a clear message. */
/* Windows cannot hold a file named con.json (or prn, aux, nul, com1..9,
 * lpt1..9), so the offline add-on ships those as _con.json. Only the local
 * copy is renamed; the CDN keeps the real name. */
function efb_offline_local_path_efb(path) {
  return String(path).replace(/\/(con|prn|aux|nul|com[1-9]|lpt[1-9])\.json$/i, '/_$1.json');
}

async function efb_fetch_address_json_efb(path) {
  // F17: one fetch per list and visit (sessionStorage efb_geo_<path>): a visitor who changes the province back and forth asks once.
  const key = 'efb_geo_' + path;
  try { const c = sessionStorage.getItem(key); if (c) { const j = JSON.parse(c); if (j && j.s !== false) return j; } } catch (e) { /* storage blocked */ }
  const base = String(efb_var.zone_area ?? ajax_object_efm.zone_area);
  const cdn = base + (base.indexOf('/public/assets/json/geo/') !== -1 ? efb_offline_local_path_efb(path) : path); // the plugin's own copy
  const urls = [cdn];
  if (fun_state_check_addon_AdnOF_setting_efb()) {
    urls.unshift(String(efb_var.images.plugin_url + '/vendor/offline/' + efb_offline_local_path_efb(path)).replaceAll('//vendor', '/vendor'));
  }
  let result = { s: false };
  for (const url of urls) {
    try { result = await fetch_json_from_url_efb(url); } catch (e) { result = { s: false }; }
    if (result && result.s !== false) { try { sessionStorage.setItem(key, JSON.stringify(result)); } catch (e) { /* full or blocked */ } return result; }
  }
  return result;
}

function efb_address_fetch_failed_efb(select_el) {
  if (select_el) {
    select_el.classList.remove('is-loading');
    select_el.disabled = false;
    select_el.innerHTML = `<option selected disabled>${efb_var.text.nothingSelected}</option>`;
  }
  const offline = typeof navigator !== 'undefined' && navigator.onLine === false;
  alert_message_efb('', offline ? efb_var.text.offlineSend : (efb_var.text.errorSomthingWrong || efb_var.text.offlineSend), 5, 'danger');
}

async function parsing_result_json_smart_address_efb(fieldType,indx_state,idField,result, autofilled=false) {
let state_el= document.getElementById(idField)

  let opt = `<option selected disabled>${efb_var.text.nothingSelected}</option>`;
  for (const key in result.r) {
      const n = efb_remove_forbidden_chrs(result.r[key].n);
      const l = efb_remove_forbidden_chrs(result.r[key].l);
      let value = result.r[key].n==result.r[key].l || result.r[key].l.length<1 ? n : `${l} (${n})`;
      let id_op= result.r[key].n.replaceAll(' ','_').toLowerCase();
      id_op = efb_remove_forbidden_chrs(id_op).replaceAll(' ','_');
      const rnd = Math.random().toString(36).replace(/[^a-z]+/g, '').substr(0, 2);
      const id = efb_remove_forbidden_chrs(result.r[key].s.toLowerCase()).replaceAll(' ','_');
      if(valj_efb[indx_state].hasOwnProperty('stylish') && Number(valj_efb[indx_state].stylish)>1){
      value =  Number(valj_efb[indx_state].stylish)==2 && l.length>1 ? l : n;
      }
      if(fieldType=="pubSelect"){
        valj_efb.push(
          {
            "id_": id+'-efb'+rnd,
            "dataId":  id+'-efb'+rnd+"-id",
            "parent":valj_efb[indx_state].id_,
            "type": "option",
            "value": value,
            's2': id,
            "id_op": id_op,
            "step": valj_efb[indx_state].step,
            "amount": valj_efb[indx_state].amount,
            "n":n,
            "l": l,
        });
      }else if(fieldType=="getStatesPovEfb"){
        opt +=`<option value="${id.toLowerCase()}" ${ id.toLowerCase()==valj_efb[indx_state].statePov.toLowerCase() ? `selected` : ''}>${value}</option>`
      }
    }
    if(fieldType=="pubSelect"){
      Object.assign(valj_efb[indx_state],{'linked':true});
      // F15 (builder only): the list loaded after the person's choice joins that choice's undo entry.
      if (typeof efbHistLateEfb === 'function') setTimeout(() => efbHistLateEfb('hLoadStates', 'Load list'), 0);
      opt += statePrevion_el_pro_efb(valj_efb[indx_state].id_, '', '', '', true,autofilled);
    }
    if(state_el!=null){
      state_el.innerHTML=opt;
      state_el.classList.remove('is-loading');
    state_el.disabled = false;
    if (window.EFBNameAddr && window.EFBNameAddr.cityRestored) window.EFBNameAddr.cityRestored(state_el);
    }else{
      setTimeout(() => {
        state_el = document.getElementById(idField);
        state_el.innerHTML=opt;
        state_el.classList.remove('is-loading');
      }, 2000);
    }

 const f= document.getElementById(idField)
 if(f!=null && f.dataset.hasOwnProperty("vid") && autofilled==false){
  const id = f.dataset.vid;
  fun_remove_row_sendback_efb(id)
  return state_el!=null ? result : opt;
 }
}

/* SPLIT §10.2: the map field (efbCreateMap and its helpers, Leaflet) is the Address & Postal add-on's (AdnADR): vendor/address. */

fun_remove_row_sendback_efb=(id)=>{
  if (typeof (sendBack_emsFormBuilder_pub) != "undefined") {
    let indx = sendBack_emsFormBuilder_pub.findIndex(x=>x.id_==id);
    if(indx!=-1){
      const row = sendBack_emsFormBuilder_pub[indx+1];
      sendBack_emsFormBuilder_pub.splice(indx,1);
      if(row!=null && row.type=='cityList'){
        indx = indx+1;
        const el = document.getElementById(row.id_+'_options');
        if(el!=null){
          el.innerHTML = `<option value="">${efb_var.text.nothingSelected}</option>`;
        }
        fun_remove_row_sendback_efb(row.id_);
      }
    }
  }
}

/**
 * BUG-01 (BUGS-FOUND 400): a drawn signature was saved stretched. The canvas kept its default 300 × 150 pixels and the
 * CSS stretched it to the field's box (240 px high, the column wide), so what the visitor drew was squeezed into the
 * saved image. Its pixels now follow its size on the page, at most twice the CSS pixels (as the typed signature's
 * EFBSign.fit does), set when the visitor starts on a blank canvas: a canvas on a step not shown yet has no size, and
 * resizing a canvas wipes it. Answers saved before keep their image. Returns the pixel ratio used.
 */
function efb_esign_fit_efb(canvas) {
  const w = canvas.clientWidth, h = canvas.clientHeight;
  if (!w || !h) return 1;
  const k = Math.min(2, Math.max(1, window.devicePixelRatio || 1));
  const W = Math.round(w * k), H = Math.round(h * k);
  if (canvas.width !== W || canvas.height !== H) {
    canvas.width = W; canvas.height = H;
    // No stylesheet sized the box (ours held back by an optimiser): keep the box it had, not the new pixel size.
    if (canvas.clientWidth !== w || canvas.clientHeight !== h) { canvas.style.width = w + 'px'; canvas.style.height = h + 'px'; }
  }
  return k;
}
/** The pen (3 CSS pixels wide, whatever the canvas's pixel ratio); a resize resets it. */
function efb_esign_pen_efb(ctx, k) {
  ctx.lineWidth = 3 * (k || 1);
  ctx.strokeStyle = "#000000";
  ctx.fillStyle = "#000000";
  ctx.lineCap = "round";
  ctx.lineJoin = "round";
}

/*
 * The signature pad, wired once per canvas whenever this file runs: the form's inline script queues the pad
 * (efb_esign_q_efb) and efb_esign_flush_efb() below wires it, so a page optimiser that delays or defers this file
 * (Hummingbird / WP Rocket / LiteSpeed "delay JS") no longer leaves a pad that does not draw (it used to be called
 * 1 s after DOMContentLoaded, before a delayed file had run). Only the canvas is changed: touch-action on it keeps a
 * finger from scrolling the page while it writes; the page's own scrolling and the body's style are the theme's.
 * Returns true once the canvas is handled, false while it (or its Drawing Board add-on) is not there yet.
 */
fun_event_esign_efb=(id,form_id,disabled,v)=>{
  const canvas = document.getElementById(id+'_');
  if (!canvas || typeof canvas.getContext !== 'function') return false;
  // Wired already (its settings come both as data and from the inline script): keep its pen as it is.
  if (canvas._efbSignBound) return true;
  // Each signature field draws on its own canvas (two on one page shared the last one's context).
  const ctx = canvas.getContext("2d");
  c2d_contex_efb = ctx;
  let ratio = 1;
  efb_esign_pen_efb(ctx, ratio);
  // F10 phase 2: a drawing board is the Drawing Board add-on's (pen, colours, eraser, undo; pointer events).
  if (canvas.dataset.board === '1') {
    if (window.EFBDraw && typeof window.EFBDraw.wire === 'function') {
      if (!canvas._efbSignBound) { canvas._efbSignBound = true; canvas.dataset.efbSignBound = '1'; window.EFBDraw.wire(canvas, id, form_id, disabled, v); }
      return true;
    }
    // The add-on's script may come after this one (delayed scripts): wait for it, then a plain pad as before.
    if (!(window.efb_esign_flush_efb && window.efb_esign_flush_efb.last)) return false;
  }

  if(disabled) return true;
  // Once per canvas. A property, not an attribute: a copy of the markup (popup, AJAX) is a new pad and is wired again.
  if (canvas._efbSignBound) return true;
  canvas._efbSignBound = true;
  canvas.dataset.efbSignBound = '1';
  // Also set here, so a theme or an optimiser that holds our stylesheet back cannot bring the page scroll back.
  canvas.style.touchAction = 'none';
  canvas.style.webkitUserSelect = 'none';
  canvas.style.userSelect = 'none';
  canvas.style.webkitTouchCallout = 'none';

  // On the first stroke of a blank canvas: pixels to the box on the page, then the pen again.
  function beginInk() {
    if (!canvas._efbInk) {
      ratio = efb_esign_fit_efb(canvas);
      canvas._efbInk = true;
    }
    efb_esign_pen_efb(ctx, ratio); // also after the typed-signature add-on wiped the canvas
    c2d_contex_efb = ctx;
  }

  function getCanvasCoordinates(canvas, event) {
    const rect = canvas.getBoundingClientRect();
    const scaleX = canvas.width / rect.width;
    const scaleY = canvas.height / rect.height;

    let clientX, clientY;
    if (event.touches && event.touches[0]) {
      clientX = event.touches[0].clientX;
      clientY = event.touches[0].clientY;
    } else {
      clientX = event.clientX;
      clientY = event.clientY;
    }

    return {
      x: (clientX - rect.left) * scaleX,
      y: (clientY - rect.top) * scaleY
    };
  }

  canvas.addEventListener("mousedown", (e) => {
    beginInk();
    window.addEventListener("mouseup", mouseEnd, true);
    draw_mouse_efb = true;
    canvas_id_efb = id;
    lastMousePostion_efb = getCanvasCoordinates(canvas, e);

    ctx.beginPath();
    ctx.arc(lastMousePostion_efb.x, lastMousePostion_efb.y, 1.5 * ratio, 0, 2 * Math.PI);
    ctx.fill();
  }, false);

  // On the window: a stroke often ends beside the box, and it is part of the signature all the same.
  const mouseEnd = () => {
    window.removeEventListener("mouseup", mouseEnd, true);
    // A stroke started on another pad and released here belongs to that pad, not this one.
    if (!draw_mouse_efb || canvas_id_efb !== id) return;
    draw_mouse_efb = false;

    const data = canvas.toDataURL();
    document.getElementById(`${id}-sig-data`).value = data;

    const el = document.getElementById(`${id}-sig-data`);
    const value = el.value;
    document.getElementById(`${id}_-message`).innerHTML='';
    document.getElementById(`${id}_-message`).style.display='none';
    const o = [{ id_: id, name: v.name, amount: v.amount, type: v.type, value: value, session: sessionPub_emsFormBuilder, form_id: form_id }];
    fun_sendBack_emsFormBuilder(o[0]);
  };

  canvas.addEventListener("mousemove", (e) => {
    if (!draw_mouse_efb) return;

    if (canvas_id_efb !== id) return;
    const currentPos = getCanvasCoordinates(canvas, e);

    ctx.beginPath();
    ctx.moveTo(lastMousePostion_efb.x, lastMousePostion_efb.y);
    ctx.lineTo(currentPos.x, currentPos.y);
    ctx.stroke();

    lastMousePostion_efb = currentPos;
  }, false);

  const touchOpt = { passive: false };
  canvas.addEventListener("touchstart", (e) => {
    if (e.touches && e.touches.length > 1) return; // two fingers: not a stroke
    if (e.cancelable) e.preventDefault();
    beginInk();
    draw_mouse_efb = true;
    canvas_id_efb = id;
    lastMousePostion_efb = getCanvasCoordinates(canvas, e);

    ctx.beginPath();
    ctx.arc(lastMousePostion_efb.x, lastMousePostion_efb.y, 1.5 * ratio, 0, 2 * Math.PI);
    ctx.fill();
  }, touchOpt);

  canvas.addEventListener("touchmove", (e) => {
    if (!draw_mouse_efb) return;
    if (e.cancelable) e.preventDefault();

    if (canvas_id_efb !== id) return;
    const currentPos = getCanvasCoordinates(canvas, e);

    ctx.beginPath();
    ctx.moveTo(lastMousePostion_efb.x, lastMousePostion_efb.y);
    ctx.lineTo(currentPos.x, currentPos.y);
    ctx.stroke();

    lastMousePostion_efb = currentPos;
  }, touchOpt);

  const touchEnd = (e) => {
    if (!draw_mouse_efb || canvas_id_efb !== id) return;
    if (e.cancelable) e.preventDefault(); // no emulated mouse events after the finger
    draw_mouse_efb = false;

    const sig = document.getElementById(`${id}-sig-data`);
    if (!sig) return;
    sig.value = canvas.toDataURL();

    /* A signature drawn with a finger is an answer too: it was written to the hidden input only and never reached
     * the answer rows, so a touch-only visitor could not send a required signature (F10-E, BUGS-FOUND). */
    const value = sig.value;
    const msg = document.getElementById(`${id}_-message`);
    if (msg) { msg.innerHTML = ''; msg.style.display = 'none'; }
    fun_sendBack_emsFormBuilder({ id_: id, name: v.name, amount: v.amount, type: v.type, value: value, session: sessionPub_emsFormBuilder, form_id: form_id });
  };
  canvas.addEventListener("touchend", touchEnd, touchOpt);
  canvas.addEventListener("touchcancel", touchEnd, false);
  return true;
}

// Wires every queued pad whose canvas is on the page; tries each one again (40 times, every 250 ms) for a canvas,
// or a Drawing Board script, that comes later; on its last try a board is wired as a plain pad (.last).
window.efb_esign_flush_efb = function () {
  const f = window.efb_esign_flush_efb;
  const q = window.efb_esign_q_efb = window.efb_esign_q_efb || [];
  // Each pad also prints its settings as data (script.efb-sign-cfg-efb), which no optimiser holds back: a pad whose
  // inline script is delayed until the first tap is wired now, before that tap.
  if (document.querySelectorAll) {
    for (const el of document.querySelectorAll('script.efb-sign-cfg-efb')) {
      if (el._efbQueued) continue;
      el._efbQueued = true;
      try { const a = JSON.parse(el.textContent); if (Array.isArray(a) && a.length >= 4) q.push(a); } catch (e) {}
    }
  }
  let waiting = false;
  for (const a of q) {
    if (!a || a.efbDone) continue;
    a.efbTries = (a.efbTries || 0) + 1;
    f.last = a.efbTries >= 40;
    try { a.efbDone = fun_event_esign_efb(a[0], a[1], a[2], a[3]) === true || f.last; } catch (e) { a.efbDone = true; }
    f.last = false;
    if (!a.efbDone) waiting = true;
  }
  // The same form twice on a page: the copy whose ids belong to the first is not wired, so it must not keep the
  // stylesheet's touch-action either (a pad that neither draws nor lets the finger scroll the page).
  if (document.querySelectorAll) for (const c of document.querySelectorAll('canvas.sign-efb[data-efb-pad]'))
    if (!c._efbSignBound && c.id && document.getElementById(c.id) !== c) c.removeAttribute('data-efb-pad');
  clearTimeout(f.timer);
  if (waiting) f.timer = setTimeout(f, 250);
};
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.efb_esign_flush_efb);
else window.efb_esign_flush_efb();

fun_state_check_addon_AdnOF_setting_efb =()=>{
  if(typeof setting_emsFormBuilder == 'undefined') {
    setting_emsFormBuilder = typeof ajax_object_efm.form_setting == 'string' ?JSON.parse(ajax_object_efm.form_setting) : ajax_object_efm.form_setting;
  }
  if(typeof efb_version!='undefined'){
   return  setting_emsFormBuilder.AdnOF==true ? true : false;
  }else{
   // On public pages each add-on is {name, active, version}, so "== true" never matched.
   const a = setting_emsFormBuilder && setting_emsFormBuilder.addons ? setting_emsFormBuilder.addons.AdnOF : null;
   return !!a && (a === true || a == 1 || a.active === true || a.active == 1);
  }
}
