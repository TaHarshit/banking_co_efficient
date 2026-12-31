<!-- ======= Footer ======= -->
    <footer id="footer" class="footer">
        <div class="copyright">
        &copy; Copyright <strong><span>Techavtra</span></strong>. All Rights Reserved
        </div>
        <div class="credits">Designed by <a href="https://techavtra.com/">Techavtra</a>
        </div>
    </footer>
    <div class="modal fade" id="confirmModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <!-- <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel">Modal title</h5>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                    </button>
                </div> -->
                <div class="modal-body">
                    {{ __('messages.delete_confirmation') }}
                </div>
                <div class="modal-footer">
                    <form method="POST" action="" id="confirm_action_form" style="display: inline;">
                        @csrf
                        <input type="hidden" name="_method" id="confirm_action_method" value="POST">
                        <button type="submit" class="btn btn-primary" id="confirm_submit_btn">{{ __('messages.confirm') }}</button>
                    </form>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                </div>
            </div>
        </div>
    </div>
<!-- End Footer -->