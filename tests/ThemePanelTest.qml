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
      property string action: ""
      property string value: ""
      property var themes: [
        {id:"alpha",name:"Alpha",author:"Jane",head:"a12345678",source:{createdCommit:"a12345678",shallow:false},sourceUrl:"https://example.invalid/alpha",stock:true,overlay:false,active:true,favorite:false,preview:"",palette:[{name:"accent",color:"#112233"}],searchText:"alpha jane",update:{status:"current",canUpdate:false}},
        {id:"beta",name:"Beta",author:"Élodie",head:"b12345678",source:{createdCommit:"b12345678",shallow:false},sourceUrl:"https://example.invalid/beta",stock:false,overlay:false,active:false,favorite:false,preview:"",palette:[{name:"accent",color:"#ffffff"}],searchText:"beta Élodie",update:{status:"unchecked",canUpdate:false}},
        {id:"markup",name:"<img src='https://example.invalid/tracker'>",author:"<b>Person</b>",head:"",source:null,sourceUrl:"",stock:false,overlay:false,active:false,favorite:false,preview:"",palette:[],searchText:"markup",update:{status:"local",canUpdate:false}}
      ]
      Commons.Translations { id: translations; directory: Qt.resolvedUrl("i18n") }
      function text(key) { return translations.t(key) }
      function metadata(theme) { return theme.name + " · " + theme.author }
      function updateText(theme) { return theme.update.status }
      function close() { closed = true }
      function refresh() { invoke("list", "") }
      function invoke(nextAction, nextValue) {
        if (busy) return
        action = nextAction
        value = nextValue
        busy = true
        timer.start()
      }
      Timer {
        id: timer
        interval: 180
        onTriggered: {
          if (testHost.action === "apply" || testHost.action === "previous") {
            var before = testHost.active
            testHost.active = testHost.action === "previous" ? testHost.previous : testHost.value
            testHost.previous = before
            testHost.previousName = before === "alpha" ? "Alpha" : "Beta"
            testHost.activeName = testHost.active === "alpha" ? "Alpha" : "Beta"
          }
          if (testHost.action === "sort") testHost.sortOrder = testHost.value
          testHost.themes = testHost.themes.map(function(theme) {
            var next = Object.assign({},theme)
            next.active = next.id === testHost.active
            if (testHost.action === "favorite" && next.id === testHost.value) next.favorite = !next.favorite
            if (testHost.action === "check" && next.id === "beta") next.update = {status:"available",canUpdate:true}
            if (testHost.action === "update" && next.id === "beta") next.update = {status:"current",canUpdate:false}
            return next
          })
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
      function init() { tryCompare(testHost,"busy",false,2000);panel.focusTarget.text="";panel.favoritesOnly=false;wait(30) }
      function list() { return findChild(panel,"themesList") }
      function row(index) { return list().itemAtIndex(index) }
      function test_01_preview_selection_does_not_apply() {
        compare(testHost.active,"alpha")
        verify(!findChild(row(0),"applyThemeButton").enabled)
        mouseClick(findChild(row(1),"selectThemeButton"))
        compare(panel.selectedId,"beta")
        compare(testHost.active,"alpha")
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
      function test_05_source_folder_and_sort_are_explicit() {
        panel.selectedId="beta"
        mouseClick(findChild(panel,"themeSourceButton"));compare(testHost.action,"source");compare(testHost.value,"beta")
        tryCompare(testHost,"busy",false,2000)
        mouseClick(findChild(panel,"themeFolderButton"));compare(testHost.action,"folder")
        tryCompare(testHost,"busy",false,2000)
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
        verify(list().height>200)
        grabImage(panel).save(Qt.resolvedUrl("theme-panel-test.png").toString().replace(/^file:\/\//,""))
      }
      function cleanup() { console.log("THEME TEST",qtest_results.functionName,qtest_results.failed) }
      function cleanupTestCase() { console.log("THEME UI FAIL COUNT",qtest_results.failCount);Qt.quit() }
    }
  }
}
