import QtQuick
import QtQuick.Window
import QtTest
import Quickshell
import qs.Commons
import qs.Commons as Commons

ShellRoot {
  Window {
    id: window
    width: 500
    height: 730
    visible: true
    color: Commons.Color.popups.background
    Item {
      id: testHost
      property string themeFont: Style.font.family
      property string active: "alpha"
      property string activeName: "Alpha"
      property string previous: ""
      property string previousName: ""
      property string sortOrder: "name"
      property bool busy: false
      property bool closed: false
      property bool failed: false
      property string message: ""
      property bool ignoreFavoriteWrites: false
      property var gallery: null
      property var urlCandidate: null
      property string delegatedSearch: ""
      property string action: ""
      property string value: ""
      property string argument: ""
      property var themes: [
        {id:"alpha",name:"Alpha",nativeName:"Alpha",canRename:false,renamed:false,canRemove:false,isSymlink:false,author:"Jane",head:"a12345678",source:{createdCommit:"a12345678",shallow:false},sourceUrl:"https://example.invalid/alpha",stock:true,overlay:false,active:true,favorite:false,preview:"",palette:[{name:"accent",color:"#112233"}],searchText:"alpha jane",update:{status:"current",canUpdate:false}},
        {id:"beta",name:"Beta",nativeName:"Beta",canRename:true,renamed:false,canRemove:true,isSymlink:false,author:"Élodie",head:"b12345678",source:{createdCommit:"b12345678",shallow:false},sourceUrl:"https://example.invalid/beta",stock:false,overlay:false,active:false,favorite:false,preview:"",palette:[{name:"accent",color:"#ffffff"}],searchText:"beta Élodie",update:{status:"unchecked",canUpdate:false}},
        {id:"markup",name:"<img src='https://example.invalid/tracker'>",author:"<b>Person</b>",canRemove:true,isSymlink:false,head:"",source:null,sourceUrl:"",stock:false,overlay:false,active:false,favorite:false,preview:"",palette:[],searchText:"markup",update:{status:"local",canUpdate:false}}
      ]
      Commons.Translations { id: translations; directory: Qt.resolvedUrl("i18n") }
      function text(key) { return translations.t(key) }
      function backgroundCount(count) { return translations.tn("backgrounds.count",count).arg(count) }
      function metadata(theme) { return theme.name + " · " + theme.author }
      function updateText(theme) { return theme.update.status }
      function close() { closed = true }
      function searchInstall(query) { delegatedSearch = query }
      function refresh() { invoke("list", "") }
      function invoke(nextAction, nextValue, nextArgument) {
        if (busy) return
        failed = false
        action = nextAction
        value = nextValue
        argument = nextArgument === undefined ? "" : nextArgument
        busy = true
        timer.start()
      }
      Timer {
        id: timer
        interval: 180
        onTriggered: {
          if (testHost.action === "apply" || testHost.action === "previous" || testHost.action === "disable") {
            var before = testHost.active
            testHost.active = testHost.action === "previous" ? testHost.previous : testHost.action === "disable" ? (testHost.previous || "beta") : testHost.value
            testHost.previous = before
            testHost.previousName = before === "alpha" ? "Alpha" : "Beta"
            testHost.activeName = testHost.active === "alpha" ? "Alpha" : "Beta"
          }
          if (testHost.action === "remove") {
            testHost.themes = testHost.themes.filter(function(theme) { return theme.id !== testHost.value })
          }
          if (testHost.action === "sort") testHost.sortOrder = testHost.value
          if (testHost.action === "backgrounds") testHost.gallery = {
            themeId:testHost.value, truncated:false, items:[
              {key:"first",name:"first.png",origin:"theme",url:"data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="},
              {key:"second",name:"second.png",origin:"additional",url:"data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="}
            ]
          }
          testHost.themes = testHost.themes.map(function(theme) {
            var next = Object.assign({},theme)
            next.active = next.id === testHost.active
            if (testHost.action === "favorite" && next.id === testHost.value && !testHost.ignoreFavoriteWrites) next.favorite = testHost.argument === "true"
            if (testHost.action === "check" && next.id === "beta") next.update = {status:"available",canUpdate:true}
            if (testHost.action === "update" && next.id === "beta") next.update = {status:"current",canUpdate:false}
            if (testHost.action === "rename" && next.id === testHost.value) {
              next.name = testHost.argument || next.nativeName
              next.renamed = testHost.argument !== ""
              next.searchText = next.id + " " + next.name + " " + next.author
            }
            return next
          })
          if (testHost.sortOrder === "favorites") testHost.themes = testHost.themes.slice().sort(function(a,b) { return Number(b.favorite)-Number(a.favorite) || a.name.localeCompare(b.name) })
          if (testHost.action === "save-as") {
            var identity = JSON.parse(testHost.argument)
            testHost.themes = testHost.themes.concat([Object.assign({},testHost.themes.filter(function(theme) { return theme.id === testHost.value })[0],{id:identity.id,name:identity.name,searchText:identity.id+" "+identity.name,active:false,favorite:false})])
          }
          if (testHost.action === "check-url") {
            var p1 = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="
            var p2 = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII="
            testHost.urlCandidate = {id:"trollsk",name:"Trollsk",repo:"https://github.com/bjarneo/omarchy-trollsk-theme",preview:p1,previews:[{label:"Nøkken",url:p1},{label:"Omarchy",url:p2}],palette:[{name:"accent",color:"#a3b385"}],installed:false,active:false}
          }
          if (testHost.action === "install-url") {
            testHost.urlCandidate = {id:"trollsk",name:"Trollsk",repo:"https://github.com/bjarneo/omarchy-trollsk-theme",installed:true,active:false}
            testHost.themes = testHost.themes.concat([{id:"trollsk",name:"Trollsk",nativeName:"Trollsk",canRename:false,renamed:false,author:"bjarneo",head:"c12345678",source:{createdCommit:"c12345678",shallow:false},sourceUrl:"https://github.com/bjarneo/omarchy-trollsk-theme",stock:false,overlay:false,active:false,favorite:false,preview:"",palette:[],searchText:"trollsk bjarneo",update:{status:"current",canUpdate:false}}])
          }
          if (testHost.action === "apply" && testHost.urlCandidate && testHost.urlCandidate.id === testHost.value) {
            testHost.urlCandidate = Object.assign({}, testHost.urlCandidate, {installed:true, active:true})
          }
          testHost.busy = false
        }
      }
    }
    ThemePanel {
      id: panel
      x: 10
      y: 10
      width: window.width - 20
      height: window.height - 20
      host: testHost
    }
    TestCase {
      name: "ThemePanel"
      when: window.visible
      function initTestCase() { wait(150) }
      function init() { tryCompare(testHost,"busy",false,2000);panel.focusTarget.text="";panel.favoritesOnly=false;panel.galleryOpen=false;panel.renameOpen=false;panel.confirmingRemoveId="";wait(30) }
      function list() { return findChild(panel,"themesList") }
      function row(index) { return list().itemAtIndex(index) }
      function test_01_preview_selection_does_not_apply() {
        compare(testHost.active,"alpha")
        compare(findChild(row(0),"applyThemeButton").iconText,"󰏤")
        compare(findChild(row(1),"applyThemeButton").iconText,"󰐊")
        mouseClick(findChild(row(1),"selectThemeButton"))
        compare(panel.selectedId,"beta")
        compare(testHost.active,"alpha")
      }
      function test_01b_apply_hover_identifies_the_whole_row() {
        var target=row(1)
        mouseMove(findChild(target,"applyThemeButton"),5,5)
        tryCompare(target,"applyHovered",true,1000)
        verify(findChild(target,"selectThemeButton").hasCursor)
        compare(testHost.active,"alpha")
        mouseMove(panel.focusTarget,5,5)
        tryCompare(target,"applyHovered",false,1000)
      }
      function test_02_unicode_typeahead_and_empty_favorites() {
        panel.focusTarget.text="élodie";compare(panel.results.length,1);compare(panel.results[0].id,"beta")
        mouseClick(findChild(panel,"favoritesOnlyButton"));compare(panel.results.length,0)
        panel.focusTarget.forceActiveFocus();keyClick(Qt.Key_Escape);compare(panel.focusTarget.text,"")
      }
      function test_03_favorite_waits_for_confirmed_state() {
        panel.focusTarget.text="beta";wait(40)
        mouseClick(findChild(row(0),"favoriteThemeButton"))
        verify(testHost.busy);verify(!panel.results[0].favorite)
        tryCompare(testHost,"busy",false,2000);verify(panel.results[0].favorite)
        mouseClick(findChild(panel,"favoritesOnlyButton"));compare(panel.results.length,1)
      }
      function test_04_apply_and_previous_are_confirmed() {
        panel.focusTarget.text="beta";wait(40)
        mouseClick(findChild(row(0),"applyThemeButton"))
        verify(testHost.busy);compare(testHost.active,"alpha")
        tryCompare(testHost,"busy",false,2000);compare(testHost.active,"beta");compare(testHost.previous,"alpha")
        mouseClick(findChild(panel,"previousThemeButton"));verify(testHost.busy);compare(testHost.active,"beta")
        tryCompare(testHost,"busy",false,2000);compare(testHost.active,"alpha")
      }
      function test_05_about_icon_and_sort_are_explicit() {
        panel.selectedId="beta"
        mouseClick(findChild(panel,"themeSourceButton"));compare(testHost.action,"source");compare(testHost.value,"beta")
        tryCompare(testHost,"busy",false,2000)
        compare(findChild(panel,"themeSourceButton").tooltipText,"About Beta")
        mouseClick(findChild(panel,"themeSortButton"));compare(testHost.sortOrder,"name")
        tryCompare(testHost,"busy",false,2000);compare(testHost.sortOrder,"favorites")
      }
      function test_06_check_and_individual_update_actions() {
        mouseClick(findChild(panel,"checkThemeUpdatesButton"));compare(testHost.action,"check")
        tryCompare(testHost,"busy",false,2000)
        panel.focusTarget.text="beta";wait(40)
        var button=findChild(row(0),"updateThemeButton");verify(button.enabled)
        mouseClick(button);compare(testHost.action,"update");compare(testHost.value,"beta")
        tryCompare(testHost,"busy",false,2000);compare(panel.results[0].update.status,"current")
      }
      function test_07_untrusted_text_stays_literal_and_list_fits() {
        panel.focusTarget.text="markup";panel.selectedId="markup";wait(40)
        var metadata=findChild(panel,"themeSourceMetadata")
        verify(metadata.text.indexOf("<img")!==-1);compare(metadata.textFormat,Text.PlainText)
        verify(!findChild(panel,"themePreviewImage").visible)
        verify(!findChild(panel,"themeSourceButton").visible)
        verify(list().height>200)
        grabImage(panel).save(Qt.resolvedUrl("theme-panel-test.png").toString().replace(/^file:\/\//,""))
      }
      function test_08_rename_is_local_and_waits_for_confirmation() {
        panel.selectedId="alpha";verify(!findChild(panel,"renameThemeButton").enabled)
        panel.selectedId="beta";mouseClick(findChild(panel,"renameThemeButton"));verify(panel.renameOpen)
        var field=findChild(panel,"themeRenameField");field.text="My Élodie theme"
        wait(40)
        mouseClick(findChild(panel,"saveThemeNameButton"));verify(testHost.busy);compare(panel.selected.name,"Beta")
        compare(testHost.argument,"My Élodie theme");tryCompare(testHost,"busy",false,2000);compare(panel.selected.name,"My Élodie theme")
        panel.focusTarget.text="élodie theme";compare(panel.results.length,1)
        mouseClick(findChild(panel,"resetThemeNameButton"));compare(panel.selected.name,"My Élodie theme")
        tryCompare(testHost,"busy",false,2000);compare(panel.selected.name,"Beta")
        compare(field.text,"Beta")
        mouseClick(findChild(panel,"cancelThemeRenameButton"));verify(!panel.renameOpen)
      }
      function test_09_backgrounds_preview_and_open_without_applying() {
        panel.selectedId="beta";var active=testHost.active
        mouseClick(findChild(panel,"browseThemeBackgroundsButton"));verify(panel.galleryOpen);compare(testHost.action,"backgrounds")
        tryCompare(testHost,"busy",false,2000)
        var browser=findChild(panel,"themeBackgroundBrowser");compare(browser.images.length,2)
        var grid=findChild(browser,"themeBackgroundsGrid");wait(100)
        mouseClick(findChild(grid.itemAtIndex(1),"selectBackgroundImageButton"));compare(browser.selectedImage.key,"second")
        compare(findChild(panel,"themePreviewImage").source.toString(),browser.selectedImage.url)
        tryCompare(findChild(panel,"themePreviewImage"),"status",Image.Ready,2000)
        mouseClick(findChild(browser,"openBackgroundImageButton"));compare(testHost.action,"background");compare(testHost.argument,"second")
        tryCompare(testHost,"busy",false,2000);compare(testHost.active,active)
        grabImage(panel).save(Qt.resolvedUrl("theme-backgrounds-test.png").toString().replace(/^file:\/\//,""))
        mouseClick(findChild(panel,"browseThemeBackgroundsButton"));verify(!panel.galleryOpen)
      }
      function test_10_empty_gallery_and_selection_changes_clear_context() {
        panel.selectedId="beta";panel.galleryOpen=true;testHost.gallery={themeId:"beta",items:[],truncated:false}
        var browser=findChild(panel,"themeBackgroundBrowser");compare(browser.images.length,0)
        verify(!findChild(browser,"openBackgroundImageButton").enabled)
        panel.selectedId="alpha";verify(!panel.galleryOpen);compare(browser.images.length,0)
      }
      function test_11_save_as_waits_for_copy_and_selects_without_apply() {
        panel.selectedId="beta";mouseClick(findChild(panel,"saveThemeAsButton"));verify(panel.copyMode);verify(panel.renameOpen)
        const name = findChild(panel,"themeRenameField")
        const folder = findChild(panel,"savedThemeIdentifierField")
        const help = findChild(panel,"themeCopyHelp")
        const save = findChild(panel,"saveThemeNameButton")
        name.text="My Own Theme";name.textEdited()
        compare(folder.text,"my-own-theme")
        folder.text="../another-theme";folder.textEdited();verify(!save.enabled)
        folder.text="My Own Theme";folder.textEdited();verify(save.enabled)
        verify(help.text.includes("/themes/my-own-theme"))
        wait(50)
        var active=testHost.active
        mouseClick(save);verify(testHost.busy);compare(panel.selectedId,"beta")
        compare(testHost.action,"save-as");compare(JSON.parse(testHost.argument).id,"my-own-theme")
        tryCompare(testHost,"busy",false,2000);compare(panel.selectedId,"my-own-theme");compare(testHost.active,active);verify(!panel.renameOpen)
      }
      function test_12_clear_icon_is_inside_search_and_keeps_focus() {
        panel.focusTarget.text="beta";wait(40)
        var clear=findChild(panel.focusTarget,"clearSearchButton");verify(clear.visible)
        verify(clear.x + clear.width <= panel.focusTarget.width)
        mouseClick(clear);compare(panel.focusTarget.text,"");verify(panel.focusTarget.activeFocus);verify(!clear.visible)
      }
      function test_13_favorite_click_during_refresh_is_queued_once() {
        panel.focusTarget.text="beta";wait(40)
        var previous=panel.results[0].favorite
        testHost.invoke("list","")
        var button=findChild(row(0),"favoriteThemeButton");verify(button.enabled)
        mouseClick(button);verify(panel.favoritePending("beta"));compare(panel.results[0].favorite,previous)
        compare(button.iconText,"…");verify(!button.enabled)
        tryVerify(function() { return !panel.favoritePending("beta") },3000)
        compare(panel.results[0].favorite,!previous);compare(testHost.action,"favorite");compare(testHost.argument,previous?"false":"true")
      }
      function test_14_favorite_hit_area_is_stable_and_sorted_result_stays_visible() {
        panel.focusTarget.text="beta";wait(40)
        var button=findChild(row(0),"favoriteThemeButton"),width=button.width,previous=panel.results[0].favorite
        mouseClick(button);compare(button.width,width)
        tryVerify(function() { return !panel.favoritePending("beta") },3000)
        compare(findChild(row(0),"favoriteThemeButton").width,width);compare(panel.results[0].favorite,!previous)
        verify(!testHost.failed)
      }
      function test_15_failed_favorite_readback_keeps_confirmed_star() {
        panel.focusTarget.text="beta";wait(40)
        var previous=panel.results[0].favorite;testHost.ignoreFavoriteWrites=true
        mouseClick(findChild(row(0),"favoriteThemeButton"))
        tryVerify(function() { return !panel.favoritePending("beta") },3000)
        compare(panel.results[0].favorite,previous);verify(testHost.failed)
        compare(testHost.message,"The favorite was not confirmed. Try again.")
        testHost.ignoreFavoriteWrites=false
      }
      function test_16_search_senses_url_checks_and_offers_install_then_apply() {
        testHost.urlCandidate = null
        panel.focusTarget.text = "https://bjarneo.github.io/pristine/#omarchy"
        wait(40)
        verify(panel.searchIsUrl)
        var prompt = findChild(panel, "themeSearchUrlPrompt")
        verify(prompt.visible)
        verify(!list().visible)
        tryCompare(testHost, "action", "check-url", 1500)
        tryCompare(testHost, "busy", false, 2000)
        verify(panel.urlCandidate !== null)
        compare(panel.urlCandidate.name, "Trollsk")
        var previewImg = findChild(prompt, "urlThemePreviewImage")
        compare(previewImg.source.toString(), panel.urlCandidate.previews[0].url)
        compare(findChild(prompt, "urlPreviewCounter").text, "1 / 2 · Nøkken")
        wait(20)
        mouseClick(findChild(prompt, "urlPreviewNextButton"))
        compare(findChild(prompt, "urlPreviewCounter").text, "2 / 2 · Omarchy")
        compare(previewImg.source.toString(), panel.urlCandidate.previews[1].url)
        var installBtn = findChild(panel, "installFoundThemeButton")
        tryVerify(function() { return installBtn.visible && installBtn.enabled && installBtn.width > 0 }, 1000)
        wait(20)
        compare(installBtn.text, "Install")
        mouseClick(installBtn)
        compare(testHost.action, "install-url")
        verify(!installBtn.enabled)
        compare(installBtn.text, "Installing…")
        tryCompare(testHost, "busy", false, 2000)
        compare(panel.selectedId, "trollsk")
        compare(installBtn.text, "Apply")
        mouseClick(installBtn)
        compare(testHost.action, "apply")
        tryCompare(testHost, "busy", false, 2000)
        compare(installBtn.text, "Active")
        verify(!installBtn.enabled)
      }
      function test_17_empty_search_delegates_to_install_tab() {
        testHost.delegatedSearch = ""
        panel.focusTarget.text = "amber"
        wait(40)
        compare(panel.results.length, 0)
        var btn = findChild(panel, "delegateSearchToInstallButton")
        verify(btn.visible && btn.enabled)
        mouseClick(btn)
        compare(testHost.delegatedSearch, "amber")
        panel.focusTarget.text = "nord"
        panel.focusTarget.forceActiveFocus()
        wait(40)
        keyClick(Qt.Key_Return)
        compare(testHost.delegatedSearch, "nord")
      }
      function test_18_disable_and_uninstall_icons_follow_omaplugctl_pattern() {
        panel.focusTarget.text = "beta"
        wait(40)
        verify(findChild(row(0), "uninstallThemeButton").visible)
        mouseClick(findChild(row(0), "applyThemeButton"))
        compare(testHost.action, "apply")
        tryCompare(testHost, "busy", false, 2000)
        wait(20)
        compare(findChild(row(0), "applyThemeButton").iconText, "󰏤")
        mouseClick(findChild(row(0), "applyThemeButton"))
        compare(testHost.action, "disable")
        tryCompare(testHost, "busy", false, 2000)
        wait(20)
        compare(findChild(row(0), "applyThemeButton").iconText, "󰐊")
        mouseClick(findChild(row(0), "uninstallThemeButton"))
        compare(panel.confirmingRemoveId, "beta")
        var confirmBtn = findChild(row(0), "confirmUninstallThemeButton")
        tryVerify(function() { return confirmBtn.visible && confirmBtn.width > 0 }, 1000)
        wait(20)
        mouseClick(confirmBtn)
        compare(testHost.action, "remove")
        tryCompare(testHost, "busy", false, 2000)
        compare(panel.results.length, 0)
      }
      function cleanup() { console.log("THEME TEST",qtest_results.functionName,qtest_results.failed) }
      function cleanupTestCase() { console.log("THEME UI FAIL COUNT",qtest_results.failCount);Qt.quit() }
    }
  }
}
