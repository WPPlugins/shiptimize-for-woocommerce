var shiptimize_label_label = shiptimizeData.shiptimize_label_label;
var shiptimize_label_click = shiptimizeData.shiptimize_label_click;
var shiptimize_label_request = shiptimizeData.shiptimize_label_request;
jQuery(function(){
    let eHeader = jQuery("body.post-type-shop_order .wrap h1");

    if (shiptimizeData.is_single_order) {
        eHeader.append('<a href="#!" onclick="shiptimize.printlabel(event,' + shiptimizeData.post_id + ')" class="page-title-action shiptimize-btn-print-label">' + shiptimizeData.shiptimize_label_label + '</a>');
    }

    if (shiptimizeData.export_message !== '') {
        var eshiptimize = jQuery(shiptimizeData.export_message);
        jQuery(".wp-header-end").before(eshiptimize);
        shiptimize.exportSuccess(shiptimizeData.login_url);
        console.log(eshiptimize.get(0));
    }


});
