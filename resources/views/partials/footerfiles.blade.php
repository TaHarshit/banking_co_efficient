@section('footerfiles')
    <a href="#" class="back-to-top d-flex align-items-center justify-content-center">
        <i class="bi bi-arrow-up-short"></i>
    </a>

    <!-- Vendor JS Files -->
    <script src="{{ url('assets/vendor/js/vendor.bundle.base.js') }}"></script>
    <script src="{{ url('assets/vendor/apexcharts/apexcharts.min.js') }}"></script>
    <script src="{{ url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ url('assets/vendor/quill/quill.min.js') }}"></script>
    <script src="{{ url('assets/vendor/simple-datatables/simple-datatables.js') }}"></script>
    <script src="{{ url('assets/vendor/tinymce/tinymce.min.js') }}"></script>
    <script src="{{ url('assets/vendor/notifIt/notifIt.min.js') }}"></script>
    @yield('pagewisescript')
    <script>
        function escapeHtml(text) {
            return String(text ?? '').replace(/[&<>"']/g, function(m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
            });
        }

        function NotifMsg(message, icon, type) {
            notif({
                msg: "<b>" + escapeHtml(type) + "</b> : " + escapeHtml(message),
                type: icon,
                position: "right",
                autohide: false
            });
        }
        $(document).ready(function(e) {
            var icon = @json(Session::get('icon', 'success')),
                message = @json(Session::get('message')),
                type = @json(ucfirst((string) Session::get('icon', 'success')));
            if (message && message !== "") {
                NotifMsg(message, icon, type);
            }
        });

        function showConfirmToast(url, method = 'POST') {
            var form = $('#confirm_action_form');
            if (form.length) {
                form.attr('action', url);
                $('#confirm_action_method').val(method);
            } else {
                $('#confirm_url').attr('href', url);
            }
            $('#confirmModal').modal('show');
        }
    </script>
    <!-- Template Main JS File -->
    <script src="{{ url('assets/js/main.js') }}"></script>
    @yield('customjs')
@endsection
